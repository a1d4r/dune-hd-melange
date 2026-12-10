// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Aidar Garikhanov

package main

import (
	"bufio"
	"bytes"
	"context"
	"errors"
	"fmt"
	"io"
	"math/rand"
	"net/http"
	"net/http/httptest"
	"os"
	"slices"
	"strconv"
	"strings"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

// genByte: the byte of the test file at off (no file in memory: the sizes go up to ~90 GB).
func genByte(off int64) byte { return byte((uint64(off) * 0x9E3779B97F4A7C15) >> 56) }

func genBytes(off int64, b []byte) {
	for i := range b {
		b[i] = genByte(off + int64(i))
	}
}

type upStub struct {
	srv     *httptest.Server
	reqs    atomic.Int64
	stallAt int64         // > 0: the first request sends that many bytes, then nothing, the connection open
	abort   chan struct{} // closed: the first request stalled at stallAt drops its connection
}

// upServer: a file of total bytes served the way of Real-Debrid (application/force-download, "bytes=S-" only); every
// request waits delay first (a new TCP+TLS), then sends at rate bytes/s (0 no limit). breakAt > 0: the first request
// drops its connection after that many bytes.
func upServer(t *testing.T, total int64, delay time.Duration, rate float64, breakAt int64) *upStub {
	u := &upStub{}
	u.srv = httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		k := u.reqs.Add(1)
		time.Sleep(delay)
		m := openRangeRe.FindStringSubmatch(r.Header.Get("Range"))
		if m == nil {
			http.Error(w, "bytes=S- only", http.StatusBadRequest)
			return
		}
		a, _ := strconv.ParseInt(m[1], 10, 64)
		if a >= total {
			http.Error(w, "out of range", http.StatusRequestedRangeNotSatisfiable)
			return
		}
		w.Header().Set("Content-Type", "application/force-download")
		w.Header().Set("Accept-Ranges", "bytes")
		w.Header().Set("ETag", `"e1"`)
		w.Header().Set("Content-Range", fmt.Sprintf("bytes %d-%d/%d", a, total-1, total))
		w.Header().Set("Content-Length", strconv.FormatInt(total-a, 10))
		w.WriteHeader(http.StatusPartialContent)
		buf := make([]byte, 32<<10)
		t0 := time.Now()
		for off := a; off < total; {
			n := min(int64(len(buf)), total-off)
			if u.stallAt > 0 && k == 1 && off-a+n > u.stallAt {
				n = u.stallAt - (off - a)
				genBytes(off, buf[:n])
				w.Write(buf[:n])
				w.(http.Flusher).Flush()
				select {
				case <-r.Context().Done():
				case <-u.abort:
					panic(http.ErrAbortHandler)
				}
				return
			}
			if breakAt > 0 && k == 1 && off-a+n > breakAt {
				n = breakAt - (off - a)
				genBytes(off, buf[:n])
				w.Write(buf[:n])
				w.(http.Flusher).Flush()
				panic(http.ErrAbortHandler)
			}
			genBytes(off, buf[:n])
			if _, err := w.Write(buf[:n]); err != nil {
				return
			}
			off += n
			if rate > 0 {
				time.Sleep(time.Until(t0.Add(time.Duration(float64(off-a) / rate * float64(time.Second)))))
			}
		}
	}))
	t.Cleanup(u.srv.Close)
	return u
}

type raRig struct {
	p    *proxy
	srv  *httptest.Server
	up   *upStub
	mu   sync.Mutex
	logs []string
}

// newRARig: a proxy (with read-ahead by cfg, nil cfg - without, the way of v3) on a real http server, in front of up,
// id "abcdef0123456789" its file.
func newRARig(t *testing.T, up *upStub, cfg *raConfig) *raRig {
	g := &raRig{up: up}
	c := up.srv.Client()
	c.CheckRedirect = checkRedirect
	logf := func(f string, a ...any) {
		g.mu.Lock()
		g.logs = append(g.logs, fmt.Sprintf(f, a...))
		g.mu.Unlock()
	}
	g.p = &proxy{dir: t.TempDir(), allow: []string{"127.0.0.1"}, client: c, hosts: &hostMap{}, sizes: map[string]int64{},
		logf: logf}
	if cfg != nil {
		g.p.ra = newReadAhead(*cfg, logf)
	}
	writeID(t, g.p.dir, "abcdef0123456789", up.srv.URL+"/d/TOKEN/Movie.mkv\n")
	g.srv = httptest.NewServer(g.p)
	t.Cleanup(g.srv.Close)
	t.Cleanup(func() { // first: the sessions go, then the servers
		if ra := g.p.ra; ra != nil {
			close(ra.stop)
			ra.mu.Lock()
			for len(ra.all) > 0 {
				ra.closeLocked(ra.all[0], "test end")
			}
			ra.mu.Unlock()
		}
		for _, l := range g.log() {
			if strings.Contains(l, "/d/") || strings.Contains(l, "TOKEN") {
				t.Errorf("a link in the log: %s", l)
			}
		}
	})
	return g
}

func (g *raRig) log() []string {
	g.mu.Lock()
	defer g.mu.Unlock()
	return append([]string(nil), g.logs...)
}

// fetch: a GET "bytes=start-" the way of the player (a new connection), n bytes read (-1 all) and the connection
// dropped. -> the bytes read, the answer, the error of reading.
func (g *raRig) fetch(t *testing.T, start, n int64) ([]byte, *http.Response, error) {
	req, _ := http.NewRequest(http.MethodGet, g.srv.URL+"/s/abcdef0123456789/Movie.mkv", nil)
	req.Header.Set("Range", fmt.Sprintf("bytes=%d-", start))
	tr := &http.Transport{DisableKeepAlives: true}
	defer tr.CloseIdleConnections()
	resp, err := (&http.Client{Transport: tr}).Do(req)
	if err != nil {
		t.Fatalf("GET bytes=%d-: %v", start, err)
	}
	defer resp.Body.Close()
	var body io.Reader = resp.Body
	if n >= 0 {
		body = io.LimitReader(resp.Body, n)
	}
	b, err := io.ReadAll(body)
	return b, resp, err
}

// check: b is the file from start, the headers those of v3 for "bytes=start-".
func check(t *testing.T, b []byte, resp *http.Response, start, total int64) {
	t.Helper()
	want := make([]byte, len(b))
	genBytes(start, want)
	if !bytes.Equal(b, want) {
		t.Fatalf("bytes=%d-: %d bytes, not those of the file", start, len(b))
	}
	if resp.StatusCode != http.StatusPartialContent ||
		resp.Header.Get("Content-Range") != fmt.Sprintf("bytes %d-%d/%d", start, total-1, total) ||
		resp.Header.Get("Content-Length") != strconv.FormatInt(total-start, 10) ||
		resp.Header.Get("Content-Type") != "video/x-matroska" || resp.Header.Get("ETag") != `"e1"` {
		t.Fatalf("bytes=%d-: HTTP %d, headers %v", start, resp.StatusCode, resp.Header)
	}
}

// settle: waits until no session is busy (the proxy saw the player drop the connection), then the sessions.
func (g *raRig) settle(t *testing.T) []*raSession {
	ra := g.p.ra
	for t0 := time.Now(); time.Since(t0) < 5*time.Second; time.Sleep(2 * time.Millisecond) {
		ra.mu.Lock()
		busy := false
		for _, s := range ra.all {
			busy = busy || s.busy
		}
		all := append([]*raSession(nil), ra.all...)
		ra.mu.Unlock()
		if !busy {
			return all
		}
	}
	t.Fatal("a session busy for 5 s")
	return nil
}

// waitFor: cond (under the lock of ra) true within 5 s.
func waitFor(t *testing.T, ra *readAhead, what string, cond func() bool) {
	t.Helper()
	for t0 := time.Now(); time.Since(t0) < 5*time.Second; time.Sleep(2 * time.Millisecond) {
		ra.mu.Lock()
		ok := cond()
		ra.mu.Unlock()
		if ok {
			return
		}
	}
	t.Fatalf("not within 5 s: %s", what)
}

// The steps of the native player of Realtek (09.12.2026): the next request near the end of what the last one sent,
// "next start - (start + sent)": mostly +6...+220 KB, sometimes up to +1.27 MB, back up to -1.4 MB.
var playerSteps = []int64{34 << 10, 220 << 10, -6 << 10, 92, -41 << 10, 1260 << 10, -1400 << 10, 500 << 10, 15 << 10,
	-387 << 10, 62 << 10, 1170 << 10}

// (a) Pieces of ~300 KB, each connection dropped, the steps of the player: the right bytes, one upstream request.
func TestReadAheadSequential(t *testing.T) {
	const total = 200 << 20
	up := upServer(t, total, 0, 0, 0)
	g := newRARig(t, up, &defaultRA)
	start := int64(3 << 20)
	for i := 0; i < 48; i++ {
		b, resp, err := g.fetch(t, start, 300<<10)
		if err != nil || len(b) != 300<<10 {
			t.Fatalf("piece %d: %d bytes, %v", i, len(b), err)
		}
		check(t, b, resp, start, total)
		all := g.settle(t)
		if len(all) != 1 {
			t.Fatalf("piece %d: %d sessions", i, len(all))
		}
		g.p.ra.mu.Lock()
		start = all[0].pos + playerSteps[i%len(playerSteps)]
		g.p.ra.mu.Unlock()
	}
	if n := up.reqs.Load(); n != 1 {
		t.Errorf("upstream requests %d, want 1", n)
	}
	hits := 0
	for _, l := range g.log() {
		if strings.Contains(l, ", hit s1 ") {
			hits++
		}
	}
	if hits != 47 {
		t.Errorf("%d hits in the log, want 47", hits)
	}
}

// (b) The start and the tail of the file in turn, and at once: a session (an upstream request) per place.
func TestReadAheadStartAndTail(t *testing.T) {
	const total = 300 << 20
	up := upServer(t, total, 0, 0, 0)
	g := newRARig(t, up, &defaultRA)
	tail := int64(total - 5051)
	var wg sync.WaitGroup
	for _, at := range []int64{0, tail} { // the way the player opens a file: both at once
		wg.Add(1)
		go func(at int64) {
			defer wg.Done()
			b, resp, err := g.fetch(t, at, 4096)
			if err != nil {
				t.Errorf("bytes=%d-: %v", at, err)
				return
			}
			check(t, b, resp, at, total)
		}(at)
	}
	wg.Wait()
	g.settle(t)
	pos := int64(4096)
	for i := 0; i < 10; i++ {
		b, resp, err := g.fetch(t, tail, -1)
		if err != nil || len(b) != 5051 {
			t.Fatalf("the tail: %d bytes, %v", len(b), err)
		}
		check(t, b, resp, tail, total)
		b, resp, err = g.fetch(t, pos, 300<<10)
		if err != nil {
			t.Fatal(err)
		}
		check(t, b, resp, pos, total)
		pos += 300 << 10
		g.settle(t)
	}
	if n := up.reqs.Load(); n != 2 {
		t.Errorf("upstream requests %d, want 2", n)
	}
}

// (c) A far jump (a seek): a new upstream request; back near the first place - its session still.
func TestReadAheadFarJump(t *testing.T) {
	const total = 1 << 30
	up := upServer(t, total, 0, 0, 0)
	g := newRARig(t, up, &defaultRA)
	for _, c := range []struct {
		at   int64
		reqs int64
	}{{0, 1}, {300 << 10, 1}, {512 << 20, 2}, {512<<20 + 400<<10, 2}, {600 << 10, 2}, {100 << 20, 3}} {
		b, resp, err := g.fetch(t, c.at, 300<<10)
		if err != nil {
			t.Fatal(err)
		}
		check(t, b, resp, c.at, total)
		g.settle(t)
		if n := up.reqs.Load(); n != c.reqs {
			t.Fatalf("after bytes=%d-: upstream requests %d, want %d", c.at, n, c.reqs)
		}
	}
}

// (d) The memory of all the sessions within its limit: an idle session goes for a new one.
func TestReadAheadMemory(t *testing.T) {
	const total = 1 << 30
	up := upServer(t, total, 0, 0, 0)
	cfg := raConfig{ahead: 1 << 20, back: 256 << 10, skip: 256 << 10, limit: 2 << 20, perID: 3, idle: time.Minute,
		busyWait: 100 * time.Millisecond, stall: 10 * time.Second, cold: 2 * time.Second}
	g := newRARig(t, up, &cfg)
	ra := g.p.ra
	for _, at := range []int64{0, 512 << 20} {
		b, resp, err := g.fetch(t, at, 100<<10)
		if err != nil {
			t.Fatal(err)
		}
		check(t, b, resp, at, total)
		g.settle(t)
		waitFor(t, ra, "the newest session reads 1 MiB ahead", func() bool {
			s := ra.all[len(ra.all)-1]
			return s.end-s.pos >= cfg.ahead
		})
	}
	waitFor(t, ra, "the first session out", func() bool { return len(ra.all) == 1 && ra.all[0].n == 2 })
	ra.mu.Lock()
	if ra.held > cfg.limit {
		t.Errorf("held %d, limit %d", ra.held, cfg.limit)
	}
	ra.mu.Unlock()
	if l := strings.Join(g.log(), "\n"); !strings.Contains(l, "s1 closed (memory)") {
		t.Errorf("no line of the session out for memory: %s", l)
	}
}

// (d) At most perID sessions of an id (the oldest idle one goes); a session with no request for idle closed.
func TestReadAheadSessionsAndIdle(t *testing.T) {
	const total = 1 << 30
	up := upServer(t, total, 0, 0, 0)
	cfg := raConfig{ahead: 128 << 10, back: 256 << 10, skip: 256 << 10, limit: 8 << 20, perID: 2, idle: time.Second,
		busyWait: 100 * time.Millisecond, stall: 10 * time.Second, cold: 2 * time.Second}
	g := newRARig(t, up, &cfg)
	ra := g.p.ra
	for _, at := range []int64{0, 256 << 20, 768 << 20} {
		b, resp, err := g.fetch(t, at, 100<<10)
		if err != nil {
			t.Fatal(err)
		}
		check(t, b, resp, at, total)
		g.settle(t)
	}
	ra.mu.Lock()
	if len(ra.all) != 2 || ra.all[0].n != 2 || ra.all[1].n != 3 {
		t.Errorf("%d sessions, want s2 and s3", len(ra.all))
	}
	ra.mu.Unlock()
	waitFor(t, ra, "no session after idle", func() bool { return len(ra.all) == 0 && ra.held == 0 })
	why := map[string]int{}
	for _, l := range g.log() {
		for _, w := range []string{"(sessions)", "(idle)"} {
			if strings.Contains(l, " closed "+w) {
				why[w]++
			}
		}
	}
	if why["(sessions)"] != 1 || why["(idle)"] != 2 {
		t.Errorf("closed: %v, want sessions 1, idle 2", why)
	}
}

// (e) The upstream drops the connection in the middle: the request on it ends short (as v3 did), the next one opens
// a new session.
func TestReadAheadUpstreamBreak(t *testing.T) {
	const total = 64 << 20
	up := upServer(t, total, 0, 0, 1<<20)
	g := newRARig(t, up, &defaultRA)
	b, _, err := g.fetch(t, 0, 2<<20)
	if err == nil || len(b) != 1<<20 {
		t.Fatalf("over the break: %d bytes, error %v; want 1 MiB and an error", len(b), err)
	}
	want := make([]byte, len(b))
	genBytes(0, want)
	if !bytes.Equal(b, want) {
		t.Fatal("the bytes before the break are not those of the file")
	}
	waitFor(t, g.p.ra, "the session closed", func() bool { return len(g.p.ra.all) == 0 })
	b, resp, err := g.fetch(t, 1<<20, 300<<10)
	if err != nil {
		t.Fatal(err)
	}
	check(t, b, resp, 1<<20, total)
	if n := up.reqs.Load(); n != 2 {
		t.Errorf("upstream requests %d, want 2", n)
	}
	broke := false
	for _, l := range g.log() {
		broke = broke || strings.Contains(l, "s1 closed (upstream")
	}
	if !broke {
		t.Errorf("no line of the break in the log: %v", g.log())
	}
}

// (e) The upstream sends 1 MiB and goes silent, the connection open: the session closed as stalled, the request on
// it ends short, the retry of the player from the same place gets the bytes from a new upstream request.
func TestReadAheadStall(t *testing.T) {
	const total = 64 << 20
	up := upServer(t, total, 0, 0, 0)
	up.stallAt = 1 << 20
	cfg := defaultRA
	cfg.stall = 300 * time.Millisecond
	g := newRARig(t, up, &cfg)
	// The player gives up on a request after a while and asks again from where it stopped.
	get := func(start, n int64) ([]byte, error) {
		req, _ := http.NewRequest(http.MethodGet, g.srv.URL+"/s/abcdef0123456789/Movie.mkv", nil)
		req.Header.Set("Range", fmt.Sprintf("bytes=%d-", start))
		tr := &http.Transport{DisableKeepAlives: true}
		defer tr.CloseIdleConnections()
		resp, err := (&http.Client{Transport: tr, Timeout: 3 * time.Second}).Do(req)
		if err != nil {
			return nil, err
		}
		defer resp.Body.Close()
		return io.ReadAll(io.LimitReader(resp.Body, n))
	}
	b, err := get(0, 2<<20)
	if err == nil || len(b) != 1<<20 {
		t.Fatalf("over the stall: %d bytes, error %v; want 1 MiB and an error", len(b), err)
	}
	b, err = get(1<<20, 300<<10)
	want := make([]byte, 300<<10)
	genBytes(1<<20, want)
	if err != nil || !bytes.Equal(b, want) {
		t.Fatalf("the retry: %d bytes, error %v; want 300 KiB of the file", len(b), err)
	}
	if n := up.reqs.Load(); n != 2 {
		t.Errorf("upstream requests %d, want 2", n)
	}
	if l := strings.Join(g.log(), "\n"); !strings.Contains(l, "s1 closed (stalled") {
		t.Errorf("no line of the stalled session: %s", l)
	}
}

// The upstream goes silent or drops its connection right at the end of what a session read, and the player asks from
// there: not a 206 with no body - the headers wait for the first byte, and a session gone with none for the request
// leaves it to a new upstream request, in the same answer.
func TestReadAheadNothingAtEnd(t *testing.T) {
	for _, drop := range []bool{false, true} {
		t.Run(map[bool]string{false: "silent", true: "dropped"}[drop], func(t *testing.T) {
			const total = 64 << 20
			up := upServer(t, total, 0, 0, 0)
			up.stallAt = 1 << 20
			up.abort = make(chan struct{})
			cfg := defaultRA
			cfg.stall = 400 * time.Millisecond
			if drop {
				cfg.stall = time.Minute
			}
			g := newRARig(t, up, &cfg)
			b, resp, err := g.fetch(t, 0, 1<<20)
			if err != nil {
				t.Fatal(err)
			}
			check(t, b, resp, 0, total)
			ra := g.p.ra
			waitFor(t, ra, "1 MiB in the session", func() bool { return len(ra.all) == 1 && ra.all[0].end == 1<<20 })
			if drop {
				time.AfterFunc(200*time.Millisecond, func() { close(up.abort) })
			}
			b, resp, err = g.fetch(t, 1<<20, 300<<10)
			if err != nil || len(b) != 300<<10 {
				t.Fatalf("from the end of the session: HTTP %d, %d bytes, error %v; want 300 KiB", resp.StatusCode, len(b), err)
			}
			check(t, b, resp, 1<<20, total)
			if n := up.reqs.Load(); n != 2 {
				t.Errorf("upstream requests %d, want 2", n)
			}
			// The line of the request is written when the proxy sees the player drop it.
			for t0 := time.Now(); !strings.Contains(strings.Join(g.log(), "\n"), "s1 gave nothing, miss s2"); {
				if time.Since(t0) > 3*time.Second {
					t.Fatalf("no line of the session with nothing: %v", g.log())
				}
				time.Sleep(5 * time.Millisecond)
			}
		})
	}
}

// A request that the player drops before the headers of the upstream (a miss): the upstream request canceled, not
// left to finish on its own.
func TestReadAheadMissCanceled(t *testing.T) {
	gone := make(chan struct{})
	up := &upStub{}
	up.srv = httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		up.reqs.Add(1)
		select {
		case <-r.Context().Done():
			close(gone)
		case <-time.After(10 * time.Second):
		}
	}))
	t.Cleanup(up.srv.Close)
	g := newRARig(t, up, &defaultRA)
	ctx, cancel := context.WithTimeout(context.Background(), 200*time.Millisecond)
	defer cancel()
	req, _ := http.NewRequestWithContext(ctx, http.MethodGet, g.srv.URL+"/s/abcdef0123456789/Movie.mkv", nil)
	req.Header.Set("Range", "bytes=0-")
	if resp, err := (&http.Client{Transport: &http.Transport{DisableKeepAlives: true}}).Do(req); err == nil {
		resp.Body.Close()
		t.Fatal("an answer, want the request dropped")
	}
	select {
	case <-gone:
	case <-time.After(3 * time.Second):
		t.Fatal("the upstream request not canceled 3 s after the player dropped its request")
	}
	// Not an error of the upstream in the log: the player dropped it.
	for t0 := time.Now(); time.Since(t0) < 3*time.Second; time.Sleep(5 * time.Millisecond) {
		l := strings.Join(g.log(), "\n")
		if strings.Contains(l, "502") || strings.Contains(l, "error") {
			t.Fatalf("an error in the log: %s", l)
		}
		if strings.Contains(l, "dropped by the player before the upstream headers") {
			return
		}
	}
	t.Fatalf("no line of the dropped request: %v", g.log())
}

// A session the player left (a seek elsewhere) stops reading ahead after cfg.cold with no request.
func TestReadAheadCold(t *testing.T) {
	const total = 256 << 20
	up := upServer(t, total, 0, 4<<20, 0)
	cfg := defaultRA
	cfg.cold = 100 * time.Millisecond
	g := newRARig(t, up, &cfg)
	b, resp, err := g.fetch(t, 0, 100<<10)
	if err != nil {
		t.Fatal(err)
	}
	check(t, b, resp, 0, total)
	g.settle(t)
	ra := g.p.ra
	time.Sleep(300 * time.Millisecond)
	ra.mu.Lock()
	end := ra.all[0].end
	ra.mu.Unlock()
	time.Sleep(500 * time.Millisecond)
	ra.mu.Lock()
	end2 := ra.all[0].end
	ra.mu.Unlock()
	if end2 != end || end >= 4<<20 {
		t.Errorf("read ahead with no request: %d, then %d bytes; want it stopped under 4 MiB", end, end2)
	}
	b, resp, err = g.fetch(t, 100<<10, 300<<10)
	if err != nil {
		t.Fatal(err)
	}
	check(t, b, resp, 100<<10, total)
	if n := up.reqs.Load(); n != 1 {
		t.Errorf("upstream requests %d, want 1", n)
	}
}

// (f) Two requests at once in one place: the second does not share the busy session; after busyWait it opens its own.
func TestReadAheadBusy(t *testing.T) {
	const total = 64 << 20
	up := upServer(t, total, 0, 0, 0)
	cfg := defaultRA
	cfg.busyWait = 100 * time.Millisecond
	g := newRARig(t, up, &cfg)
	req, _ := http.NewRequest(http.MethodGet, g.srv.URL+"/s/abcdef0123456789/Movie.mkv", nil)
	req.Header.Set("Range", "bytes=0-")
	resp, err := http.DefaultClient.Do(req) // held open, not read
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()
	time.Sleep(200 * time.Millisecond) // the first request stuck in writing: the buffers of the socket full
	ra := g.p.ra
	ra.mu.Lock()
	at := ra.all[0].pos - 100<<10
	ra.mu.Unlock()
	t0 := time.Now()
	b, resp2, err := g.fetch(t, at, 300<<10)
	if err != nil {
		t.Fatal(err)
	}
	check(t, b, resp2, at, total)
	if n := up.reqs.Load(); n != 2 || time.Since(t0) < cfg.busyWait {
		t.Errorf("upstream requests %d, want 2; after %s, want busyWait %s first", n, time.Since(t0), cfg.busyWait)
	}
	first := make([]byte, 100<<10)
	if _, err := io.ReadFull(resp.Body, first); err != nil {
		t.Fatal(err)
	}
	check(t, first, resp, 0, total)
}

// A request without Range: 200 and the whole file from a session, as v3 passed it.
func TestReadAheadNoRange(t *testing.T) {
	const total = 8 << 20
	up := upServer(t, total, 0, 0, 0)
	g := newRARig(t, up, &defaultRA)
	resp, err := http.Get(g.srv.URL + "/s/abcdef0123456789/Movie.mkv")
	if err != nil {
		t.Fatal(err)
	}
	b, err := io.ReadAll(resp.Body)
	resp.Body.Close()
	want := make([]byte, total)
	genBytes(0, want)
	if err != nil || resp.StatusCode != http.StatusOK || !bytes.Equal(b, want) || resp.Header.Get("Content-Range") != "" ||
		resp.ContentLength != total || resp.Header.Get("Content-Type") != "video/x-matroska" {
		t.Fatalf("no Range: HTTP %d, %d bytes, %v, headers %v", resp.StatusCode, len(b), err, resp.Header)
	}
}

// An error of the upstream for "bytes=0-" (mel_px_check_link of the plugin asks so before the player): to the player
// with its code through openRA and relay, no session made.
func TestReadAheadUpstreamError(t *testing.T) {
	for _, code := range []int{http.StatusServiceUnavailable, http.StatusNotFound} {
		up := &upStub{}
		up.srv = httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			up.reqs.Add(1)
			http.Error(w, "upstream says no", code)
		}))
		t.Cleanup(up.srv.Close)
		g := newRARig(t, up, &defaultRA)
		b, resp, err := g.fetch(t, 0, -1)
		if err != nil || resp.StatusCode != code || !strings.Contains(string(b), "upstream says no") {
			t.Fatalf("upstream %d: HTTP %d, %q, %v", code, resp.StatusCode, b, err)
		}
		g.p.ra.mu.Lock()
		n := len(g.p.ra.all)
		g.p.ra.mu.Unlock()
		if n != 0 || up.reqs.Load() != 1 {
			t.Errorf("upstream %d: %d sessions, %d upstream requests; want 0 and 1", code, n, up.reqs.Load())
		}
		if l := g.log(); !slices.ContainsFunc(l, func(s string) bool {
			return strings.Contains(s, fmt.Sprintf("HTTP %d", code)) && strings.Contains(s, "no session")
		}) {
			t.Errorf("upstream %d: no line of it with \"no session\" in the log: %q", code, l)
		}
	}
}

type replayReq struct {
	start, n int64 // n -1: to the end of the file
}

// replayTrace: the requests of a trace (time, id, start, bytes, seconds, stopped; a header line) of one id, the size
// of the file (the end of a request read to the end, else past the last byte).
func replayTrace(t *testing.T, path, id string) ([]replayReq, int64) {
	f, err := os.Open(path)
	if err != nil {
		t.Fatal(err)
	}
	defer f.Close()
	var reqs []replayReq
	var total, last int64
	sc := bufio.NewScanner(f)
	for sc.Scan() {
		c := strings.Split(sc.Text(), "\t")
		if len(c) < 6 || c[1] != id {
			continue
		}
		start, err1 := strconv.ParseInt(c[2], 10, 64)
		n, err2 := strconv.ParseInt(c[3], 10, 64)
		if err1 != nil || err2 != nil {
			continue
		}
		last = max(last, start+n)
		if c[5] == "0" {
			total = start + n
			n = -1
		}
		reqs = append(reqs, replayReq{start, n})
	}
	if len(reqs) == 0 {
		t.Fatalf("no requests of %s in the trace", id)
	}
	if total == 0 {
		total = last + 1
	}
	return reqs, total
}

// syntheticTrace: the pattern of the native player of Realtek, made up: the start of a file read and its tail, a
// seek, then pieces of ~0.3 MB with the steps of playerSteps, the tail now and then, a seek every 100 requests.
func syntheticTrace() ([]replayReq, int64) {
	const total = 20 << 30
	rnd := rand.New(rand.NewSource(1))
	reqs := []replayReq{{total - 5000, -1}, {0, 600 << 10}, {7345, 100 << 10}, {total - 5000, -1}, {0, 300 << 10}}
	pos := int64(5 << 30)
	for i := 0; i < 260; i++ {
		if i%100 == 0 {
			pos = rnd.Int63n(total - 1<<30)
		}
		if i%40 == 20 {
			reqs = append(reqs, replayReq{total - 200<<10, -1})
		}
		n := 270<<10 + rnd.Int63n(100<<10)
		reqs = append(reqs, replayReq{pos, n})
		pos = max(pos+n+playerSteps[rnd.Intn(len(playerSteps))], 0)
	}
	return reqs, total
}

// TestReplay: a trace of the requests of the player against the proxy with read-ahead and without (v3), upstream
// with MEL_PROXY_DELAY (250ms) per request and MEL_PROXY_RATE MiB/s (12) per connection. Off unless MEL_PROXY_REPLAY:
// "synthetic" or a trace file (tab-separated: time, id, start, bytes, seconds, stopped) with MEL_PROXY_REPLAY_ID.
// The requests go one after another, as fast as the proxy answers.
//
//	MEL_PROXY_REPLAY=synthetic go test -run TestReplay -v
func TestReplay(t *testing.T) {
	src := os.Getenv("MEL_PROXY_REPLAY")
	if src == "" {
		t.Skip("MEL_PROXY_REPLAY not set")
	}
	delay, rate := 250*time.Millisecond, 12.0
	if v, err := time.ParseDuration(os.Getenv("MEL_PROXY_DELAY")); err == nil {
		delay = v
	}
	if v, err := strconv.ParseFloat(os.Getenv("MEL_PROXY_RATE"), 64); err == nil && v > 0 {
		rate = v
	}
	reqs, total := syntheticTrace()
	if src != "synthetic" {
		reqs, total = replayTrace(t, src, os.Getenv("MEL_PROXY_REPLAY_ID"))
	}
	for _, mode := range []string{"v3", "v4"} {
		up := upServer(t, total, delay, rate*1048576, 0)
		var cfg *raConfig
		if mode == "v4" {
			cfg = &defaultRA
		}
		g := newRARig(t, up, cfg)
		var got int64
		t0 := time.Now()
		for _, q := range reqs {
			b, _, err := g.fetch(t, q.start, q.n)
			if err != nil && !errors.Is(err, io.EOF) {
				t.Fatalf("%s bytes=%d-: %v", mode, q.start, err)
			}
			got += int64(len(b))
		}
		secs := time.Since(t0).Seconds()
		t.Logf("%s: %d requests, %d to upstream, %.1f MiB in %.1f s, %.2f MiB/s (upstream %s per request, %.0f MiB/s)",
			mode, len(reqs), up.reqs.Load(), float64(got)/1048576, secs, float64(got)/1048576/secs, delay, rate)
	}
}
