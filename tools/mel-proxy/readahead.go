// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Aidar Garikhanov

package main

// Read-ahead. The native player of Realtek reads a file by a new GET "Range: bytes=S-" per piece of ~0.3-6 MB and
// drops the connection; Real-Debrid speaks HTTP/1.1 only, so each dropped response costs a new TCP+TLS (~0.3 s) to
// it. A session keeps the upstream response of "bytes=S-" after the player drops it, reads on into memory and serves
// the next request near the same place from there: one upstream request per place in the file, not per piece.

import (
	"context"
	"crypto/tls"
	"errors"
	"fmt"
	"io"
	"net/http"
	"regexp"
	"strconv"
	"strings"
	"sync"
	"time"
)

// The buffer of a session is a list of chunks of this size, all full but the last.
const raChunk = 64 << 10

type raConfig struct {
	ahead    int64         // read this far ahead of the player
	back     int64         // keep this much behind the player, for its steps back
	skip     int64         // a request at most this far past the bytes read waits for them, else a new session
	limit    int64         // the memory of all the sessions
	perID    int           // the most sessions of one id (the start and the tail of a file, a seek)
	idle     time.Duration // close a session with no request this long
	busyWait time.Duration // a request for a session busy with another request waits this long, then opens its own
	stall    time.Duration // close a session whose upstream sent no byte this long (while read, not while it waits)
	cold     time.Duration // a session with no request this long reads no further ahead (left after a seek)
}

var defaultRA = raConfig{ahead: 16 << 20, back: 4 << 20, skip: 2 << 20, limit: 48 << 20, perID: 3,
	idle: 30 * time.Second, busyWait: 500 * time.Millisecond, stall: 8 * time.Second, cold: 2 * time.Second}

// readAhead: the sessions of the proxy. One mutex and one cond for all of them: a few sessions, a few requests a
// second.
type readAhead struct {
	cfg  raConfig
	logf func(format string, args ...any)
	mu   sync.Mutex
	cond *sync.Cond
	all  []*raSession
	held int64 // the bytes of the chunks of all the sessions
	n    int   // sessions opened = upstream requests of the sessions
	stop chan struct{}
}

type raSession struct {
	n          int
	id, link   string
	total      int64
	hdr        http.Header // for the player: Content-Type (by mediaType), Accept-Ranges, Last-Modified, ETag
	cipher     string
	src        io.ReadCloser // the bytes of the file from base on, in order
	cancel     context.CancelFunc
	chunks     [][]byte
	base, end  int64     // the file offsets of the first byte of the chunks and past the last one
	pos        int64     // where the player is: the end of what the last request sent
	busy       bool      // a request is being served
	reading    bool      // fill is in src.Read
	progress   time.Time // when fill went into src.Read or got bytes from it
	done       bool      // src ended at total
	closed     bool
	t0, last   time.Time
	reqs       int
	sent, read int64
}

func newReadAhead(cfg raConfig, logf func(string, ...any)) *readAhead {
	ra := &readAhead{cfg: cfg, logf: logf, stop: make(chan struct{})}
	ra.cond = sync.NewCond(&ra.mu)
	go ra.janitor(min(max(min(cfg.idle, cfg.stall)/4, 10*time.Millisecond), 5*time.Second))
	return ra
}

// closeStalledLocked: closes the sessions whose upstream sent nothing for cfg.stall; the requests waiting for their
// bytes end, the next request from there opens a new upstream request.
func (ra *readAhead) closeStalledLocked() {
	for _, s := range append([]*raSession(nil), ra.all...) {
		if s.reading && time.Since(s.progress) >= ra.cfg.stall {
			ra.closeLocked(s, fmt.Sprintf("stalled at %d, nothing for %.0f s", s.end, time.Since(s.progress).Seconds()))
		}
	}
}

// janitor: closes the sessions with no request for cfg.idle and the stalled ones.
func (ra *readAhead) janitor(tick time.Duration) {
	t := time.NewTicker(tick)
	defer t.Stop()
	for {
		select {
		case <-ra.stop:
			return
		case <-t.C:
		}
		ra.mu.Lock()
		ra.closeStalledLocked()
		for _, s := range append([]*raSession(nil), ra.all...) {
			if !s.busy && time.Since(s.last) >= ra.cfg.idle {
				ra.closeLocked(s, "idle")
			}
		}
		ra.mu.Unlock()
	}
}

var openRangeRe = regexp.MustCompile(`^bytes=([0-9]{1,18})-$`)

// openRange: "bytes=S-" -> S; "" (no Range) -> 0, whole.
func openRange(rng string) (start int64, whole, ok bool) {
	if rng == "" {
		return 0, true, true
	}
	m := openRangeRe.FindStringSubmatch(strings.TrimSpace(rng))
	if m == nil {
		return 0, false, false
	}
	n, err := strconv.ParseInt(m[1], 10, 64)
	return n, false, err == nil
}

// sessionTotal: the size of the file from the answer to "bytes=start-": 206 with Content-Range start-(total-1)/total.
func sessionTotal(resp *http.Response, start int64) (int64, bool) {
	if resp.StatusCode != http.StatusPartialContent {
		return 0, false
	}
	m := crRe.FindStringSubmatch(strings.TrimSpace(resp.Header.Get("Content-Range")))
	if m == nil || m[3] == "*" {
		return 0, false
	}
	a, err1 := strconv.ParseInt(m[1], 10, 64)
	b, err2 := strconv.ParseInt(m[2], 10, 64)
	total, err3 := strconv.ParseInt(m[3], 10, 64)
	if err1 != nil || err2 != nil || err3 != nil || a != start || b != total-1 || total <= start {
		return 0, false
	}
	return total, true
}

// sessionSource: what fills the buffer of a session, the bytes of the file from start on, in order. Now the body of
// the one answer to "bytes=start-"; the seam for a parallel fetch (ranges "bytes=a-b" on several connections).
func sessionSource(resp *http.Response, start, total int64) io.ReadCloser {
	return struct {
		io.Reader
		io.Closer
	}{io.LimitReader(resp.Body, total-start), resp.Body}
}

// acquire: an open session of id and link that can serve from start, made busy; nil if none (a busy one is waited
// for up to cfg.busyWait). delta: start - where the player was in it.
func (ra *readAhead) acquire(ctx context.Context, id, link string, start int64) (*raSession, int64) {
	deadline := time.Now().Add(ra.cfg.busyWait)
	wake := func() { ra.mu.Lock(); ra.cond.Broadcast(); ra.mu.Unlock() }
	t := time.AfterFunc(ra.cfg.busyWait, wake)
	defer t.Stop()
	defer context.AfterFunc(ctx, wake)()
	ra.mu.Lock()
	defer ra.mu.Unlock()
	for {
		ra.closeStalledLocked()
		var free, buffered *raSession
		busy := false
		for _, s := range ra.all {
			if s.id != id || s.link != link || start < s.base || start >= s.total ||
				(start > s.end && (s.done || start-s.end > ra.cfg.skip)) {
				continue
			}
			if s.busy {
				busy = true
			} else if start <= s.end && buffered == nil {
				buffered = s
			} else if free == nil {
				free = s
			}
		}
		if buffered != nil {
			free = buffered
		}
		if free != nil {
			delta := start - free.pos
			free.busy, free.pos, free.last = true, start, time.Now()
			free.reqs++
			ra.trimLocked(free)
			ra.cond.Broadcast()
			return free, delta
		}
		if !busy || ctx.Err() != nil || !time.Now().Before(deadline) {
			return nil, 0
		}
		ra.cond.Wait()
	}
}

// open: a new session, busy, from the answer resp to "bytes=start-" of a file of total bytes.
func (ra *readAhead) open(id, link string, start, total int64, resp *http.Response, cancel context.CancelFunc) *raSession {
	hdr := http.Header{}
	for _, h := range passHeaders {
		if v := resp.Header.Get(h); v != "" && h != "Content-Length" && h != "Content-Range" {
			hdr.Set(h, v)
		}
	}
	if ct := respType(resp); ct != "" {
		hdr.Set("Content-Type", ct)
	}
	cipher := ""
	if resp.TLS != nil {
		cipher = ", " + tls.CipherSuiteName(resp.TLS.CipherSuite)
	}
	now := time.Now()
	s := &raSession{id: id, link: link, total: total, hdr: hdr, cipher: cipher, src: sessionSource(resp, start, total),
		cancel: cancel, base: start, end: start, pos: start, busy: true, t0: now, last: now, reqs: 1}
	ra.mu.Lock()
	ra.n++
	s.n = ra.n
	// The oldest idle sessions of the id over cfg.perID go.
	for {
		var old *raSession
		k := 0
		for _, v := range ra.all {
			if v.id == id {
				k++
				if !v.busy && (old == nil || v.last.Before(old.last)) {
					old = v
				}
			}
		}
		if k < ra.cfg.perID || old == nil {
			break
		}
		ra.closeLocked(old, "sessions")
	}
	ra.all = append(ra.all, s)
	ra.mu.Unlock()
	go ra.fill(s)
	return s
}

// fill: reads src into the chunks of s, up to cfg.ahead past the player, within cfg.limit for all the sessions
// (over it - the oldest idle session goes; none - waits, unless the player waits for the bytes of s); a session
// with no request for cfg.cold waits for one.
func (ra *readAhead) fill(s *raSession) {
	defer s.src.Close()
	for {
		ra.mu.Lock()
		for !s.closed && !s.done {
			if s.end-s.pos < ra.cfg.ahead && (s.busy || time.Since(s.last) < ra.cfg.cold) {
				k := len(s.chunks)
				if (k > 0 && len(s.chunks[k-1]) < raChunk) || ra.held+raChunk <= ra.cfg.limit || (s.busy && s.pos >= s.end) {
					break
				}
				if ra.evictLocked(s) {
					continue
				}
			}
			ra.cond.Wait()
		}
		if s.closed || s.done {
			ra.mu.Unlock()
			return
		}
		k := len(s.chunks)
		if k == 0 || len(s.chunks[k-1]) == raChunk {
			s.chunks = append(s.chunks, make([]byte, 0, raChunk))
			ra.held += raChunk
			k++
		}
		c := s.chunks[k-1]
		s.reading, s.progress = true, time.Now()
		ra.mu.Unlock()
		// Only the bytes past len(c) are written here; the requests read below it.
		n, err := s.src.Read(c[len(c):cap(c)])
		ra.mu.Lock()
		s.reading = false
		if s.closed {
			ra.mu.Unlock()
			return
		}
		// The chunk of c is still the last one: trimLocked keeps it, only fill appends.
		s.chunks[len(s.chunks)-1] = c[:len(c)+n]
		s.end += int64(n)
		s.read += int64(n)
		if s.end >= s.total {
			s.done = true
		} else if err == io.EOF {
			ra.closeLocked(s, fmt.Sprintf("upstream ended at %d of %d", s.end, s.total))
		} else if err != nil {
			ra.closeLocked(s, "upstream: "+cleanErr(err))
		}
		ra.cond.Broadcast()
		ra.mu.Unlock()
	}
}

// evictLocked: closes the least recently used idle session other than s; false if none.
func (ra *readAhead) evictLocked(s *raSession) bool {
	var old *raSession
	for _, v := range ra.all {
		if v != s && !v.busy && (old == nil || v.last.Before(old.last)) {
			old = v
		}
	}
	if old == nil {
		return false
	}
	ra.closeLocked(old, "memory")
	return true
}

// trimLocked: drops the chunks wholly more than cfg.back behind the player.
func (ra *readAhead) trimLocked(s *raSession) {
	for len(s.chunks) > 1 && s.base+raChunk <= s.pos-ra.cfg.back {
		s.chunks[0] = nil
		s.chunks = s.chunks[1:]
		s.base += raChunk
		ra.held -= raChunk
	}
}

func (ra *readAhead) releaseLocked(s *raSession) {
	ra.held -= int64(len(s.chunks)) * raChunk
	s.chunks = nil
}

// closeLocked: s out of the list, its upstream request canceled, one line of totals; its chunks go now or when its
// request ends.
func (ra *readAhead) closeLocked(s *raSession, why string) {
	if s.closed {
		return
	}
	s.closed = true
	for i, v := range ra.all {
		if v == s {
			ra.all = append(ra.all[:i], ra.all[i+1:]...)
			break
		}
	}
	s.cancel()
	if !s.busy {
		ra.releaseLocked(s)
	}
	ra.logf("%s s%d closed (%s): %d requests, %.1f MiB to the player, %.1f MiB from upstream in %.0f s, RSS %s",
		short(s.id), s.n, why, s.reqs, float64(s.sent)/1048576, float64(s.read)/1048576, time.Since(s.t0).Seconds(), rss())
	ra.cond.Broadcast()
}

// errNoBytes: the session ended (its upstream silent or gone) with no byte for the request; no headers sent yet.
var errNoBytes = errors.New("no byte from the session")

// serve: the answer to the player from s, which acquire or open made busy: 206 from start (200, the whole file, for
// a request with no Range), the bytes as they come; s idle again after it. The headers go with the first byte: a
// session that ends with none for start answers nothing (code 0, errNoBytes), the request is left to a new upstream
// request; a request dropped before it - code 0 and the error of its context. mel_px_check_link of the plugin relies on
// it: the status of "bytes=0-" is that of the upstream (an error relayed by openRA), sent before the first byte only.
func (ra *readAhead) serve(w http.ResponseWriter, r *http.Request, s *raSession, start int64, whole bool) (int, int64, error) {
	defer func() {
		ra.mu.Lock()
		s.busy, s.last = false, time.Now()
		if s.closed {
			ra.releaseLocked(s)
		}
		ra.cond.Broadcast()
		ra.mu.Unlock()
	}()
	ctx := r.Context()
	defer context.AfterFunc(ctx, func() { ra.mu.Lock(); ra.cond.Broadcast(); ra.mu.Unlock() })()
	ra.mu.Lock()
	for start >= s.end && !s.closed && ctx.Err() == nil {
		ra.cond.Wait()
	}
	ready := start < s.end
	ra.mu.Unlock()
	if err := ctx.Err(); err != nil {
		return 0, 0, err
	}
	if !ready {
		return 0, 0, errNoBytes
	}
	for k, v := range s.hdr {
		w.Header()[k] = v
	}
	code := http.StatusPartialContent
	if whole {
		code = http.StatusOK
	} else {
		w.Header().Set("Content-Range", fmt.Sprintf("bytes %d-%d/%d", start, s.total-1, s.total))
	}
	w.Header().Set("Content-Length", strconv.FormatInt(s.total-start, 10))
	w.WriteHeader(code)
	off := start
	for off < s.total {
		ra.mu.Lock()
		for off >= s.end && !s.done && !s.closed && ctx.Err() == nil {
			ra.cond.Wait()
		}
		if err := ctx.Err(); err != nil {
			ra.mu.Unlock()
			return code, off - start, err
		}
		if off >= s.end {
			ra.mu.Unlock()
			return code, off - start, errors.New("upstream gone")
		}
		i, lo := (off-s.base)/raChunk, (off-s.base)%raChunk
		view := s.chunks[i][lo:]
		ra.mu.Unlock()
		n, err := w.Write(view)
		ra.mu.Lock()
		off += int64(n)
		s.pos = off
		s.sent += int64(n)
		ra.trimLocked(s)
		ra.cond.Broadcast()
		ra.mu.Unlock()
		if err != nil {
			return code, off - start, err
		}
	}
	return code, off - start, nil
}

// serveRA: a GET "bytes=S-" or with no Range through a session: one that can serve from S, else a new upstream
// request "bytes=S-". An answer that cannot start a session (not 206 from S with the size) goes to the player as it
// is, the way of relay. A session that ends with no byte for the request (serve: errNoBytes) - a new upstream request,
// once. One line to the log, as relay, plus hit or miss and the session.
func (p *proxy) serveRA(w http.ResponseWriter, r *http.Request, id, link, shown string, start int64, whole bool, t0 time.Time) {
	s, delta := p.ra.acquire(r.Context(), id, link, start)
	tag := ""
	if s != nil {
		tag = fmt.Sprintf(", hit s%d %+d KiB", s.n, delta/1024)
	} else if s, tag = p.openRA(w, r, id, link, shown, start, t0, ""); s == nil {
		return
	}
	code, sent, err := p.ra.serve(w, r, s, start, whole)
	if errors.Is(err, errNoBytes) {
		if s, tag = p.openRA(w, r, id, link, shown, start, t0, fmt.Sprintf("%s, s%d gave nothing", tag, s.n)); s == nil {
			return
		}
		if code, sent, err = p.ra.serve(w, r, s, start, whole); errors.Is(err, errNoBytes) {
			p.logf("%s GET %s: s%d gave nothing too, %.2f s%s -> 502", short(id), shown, s.n, time.Since(t0).Seconds(), tag)
			http.Error(w, "upstream failed", http.StatusBadGateway)
			return
		}
	}
	secs := time.Since(t0).Seconds()
	if code == 0 {
		p.logf("%s GET %s: dropped by the player before the first byte, %.2f s%s%s", short(id), shown, secs, tag, s.cipher)
		return
	}
	note := ""
	if err != nil {
		note = ", stopped: " + cleanErr(err)
	}
	p.logf("%s GET %s: HTTP %d, %d bytes in %.2f s, %.2f MiB/s%s%s%s", short(id), shown, code, sent, secs,
		float64(sent)/1048576/max(secs, 0.001), tag, s.cipher, note)
}

// openRA: a new upstream request "bytes=start-" and a session (busy) on its answer -> the session and tag plus its
// miss; nil when the player is answered here (an error, a request dropped, an answer that cannot start a session -
// relayed), its line in the log with tag.
func (p *proxy) openRA(w http.ResponseWriter, r *http.Request, id, link, shown string, start int64, t0 time.Time,
	tag string) (*raSession, string) {
	t1 := time.Now()
	// Until the headers the request is the player's (it drops it - canceled), then the session's.
	ctx, cancel := context.WithCancel(context.Background())
	stop := context.AfterFunc(r.Context(), cancel)
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, link, nil)
	if err != nil {
		cancel()
		http.Error(w, "bad link", http.StatusBadRequest)
		return nil, ""
	}
	req.Header.Set("Range", fmt.Sprintf("bytes=%d-", start))
	if v := r.Header.Get("User-Agent"); v != "" {
		req.Header.Set("User-Agent", v)
	}
	resp, err := p.client.Do(req)
	if !stop() && err == nil {
		resp.Body.Close()
		err = r.Context().Err()
	}
	if err != nil {
		cancel()
		if r.Context().Err() != nil {
			// Not an error of the upstream: the player went on without this request.
			p.logf("%s GET %s: dropped by the player before the upstream headers, %.2f s%s", short(id), shown,
				time.Since(t0).Seconds(), tag)
			return nil, ""
		}
		p.logf("%s GET %s: error %s, %.2f s%s -> 502", short(id), shown, cleanErr(err), time.Since(t0).Seconds(), tag)
		http.Error(w, "upstream failed", http.StatusBadGateway)
		return nil, ""
	}
	up := time.Since(t1).Seconds()
	total, ok := sessionTotal(resp, start)
	if !ok {
		defer cancel()
		defer resp.Body.Close()
		code, sent, cerr := p.relay(w, r, resp)
		p.logDone(id, r.Method, shown, code, sent, t0, resp, cerr, tag+", no session")
		return nil, ""
	}
	s := p.ra.open(id, link, start, total, resp, cancel)
	return s, fmt.Sprintf("%s, miss s%d (upstream %.2f s)", tag, s.n, up)
}
