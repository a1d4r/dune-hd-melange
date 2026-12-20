// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Aidar Garikhanov

package main

import (
	"context"
	"crypto/tls"
	"errors"
	"fmt"
	"io"
	"mime"
	"net"
	"net/http"
	"net/url"
	"os"
	"path"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"sync"
	"sync/atomic"
	"time"
)

// The response headers passed to the player as they are; Content-Length is set
// by the proxy for a 206 (the length of its Content-Range).
var passHeaders = []string{"Content-Type", "Content-Length", "Content-Range", "Accept-Ranges", "Last-Modified", "ETag"}

// The type by the extension of the path of a link, for an upstream Content-Type that is not video/* or audio/*
// (Real-Debrid: application/force-download, which the native player of Realtek does not play).
var extTypes = map[string]string{
	".mkv":  "video/x-matroska",
	".mp4":  "video/mp4",
	".m4v":  "video/mp4",
	".avi":  "video/x-msvideo",
	".ts":   "video/mp2t",
	".m2ts": "video/mp2t",
	".webm": "video/webm",
	".mov":  "video/quicktime",
}

// mediaType: ct if it is video/* or audio/*, else the type by the extension of the path of u, else by the extension of
// the name of the file in cd, the Content-Disposition of the answer (TorBox: a path with no extension,
// application/octet-stream), else ct as it is.
func mediaType(ct string, u *url.URL, cd string) string {
	t := strings.ToLower(strings.TrimSpace(ct))
	if strings.HasPrefix(t, "video/") || strings.HasPrefix(t, "audio/") || u == nil {
		return ct
	}
	if v, ok := extTypes[strings.ToLower(path.Ext(u.Path))]; ok {
		return v
	}
	// filename*=UTF-8''... decoded into "filename" too.
	if _, params, err := mime.ParseMediaType(cd); err == nil {
		if v, ok := extTypes[strings.ToLower(path.Ext(params["filename"]))]; ok {
			return v
		}
	}
	return ct
}

// respType: the type for the player of the answer resp: mediaType by the path of its link (the last one after the
// redirects) and its Content-Disposition.
func respType(resp *http.Response) string {
	return mediaType(resp.Header.Get("Content-Type"), resp.Request.URL, resp.Header.Get("Content-Disposition"))
}

// The request headers passed upstream as they are (Range may be rewritten first).
var fwdHeaders = []string{"If-Range", "User-Agent"}

var (
	// An id of the plugin: 32 hex characters (mel_setup_rand_hex in proxy.php).
	idRe      = regexp.MustCompile(`^[0-9a-f]{32}$`)
	suffixRe  = regexp.MustCompile(`^bytes=-([0-9]{1,18})$`)
	crRe      = regexp.MustCompile(`^bytes ([0-9]{1,18})-([0-9]{1,18})/([0-9]{1,18}|\*)$`)
	urlInText = regexp.MustCompile(`https?://[^\s"']+`)
)

// The most redirects followed for one request.
const maxRedirects = 5

// The most bytes of an id file read.
const maxIDFile = 8192

type proxy struct {
	dir    string   // the folder of the id files (<dir>/<id>: the https link, then an IP of its host, optional)
	allow  []string // the hosts (and their subdomains) an id file may point to
	client *http.Client
	hosts  *hostMap
	logf   func(format string, args ...any)
	ra     *readAhead    // nil: every request to upstream as it is
	stall  time.Duration // relay: no byte of an upstream Read for this long cancels it; 0: defaultRA.stall

	mu    sync.Mutex
	sizes map[string]int64 // the size of a link by HEAD, for "bytes=-N"

	// atomic.Int64: aligned for the 64-bit atomics of GOARCH=arm (a plain int64 field panics there).
	active atomic.Int64 // requests in progress
	last   atomic.Int64 // nanoseconds since procStart (monotonic) of the last request or ping
}

// procStart: the reference of the monotonic clock of this process (time.Since): last is an offset from it, not a
// wall-clock time, so a jump of NTP does not move the kill timers.
var procStart = time.Now()

// hostMap: host -> IP to dial instead of resolving the host (the second line of an id file).
type hostMap struct{ m sync.Map }

func (h *hostMap) set(host, ip string) { h.m.Store(strings.ToLower(host), ip) }

func (h *hostMap) get(host string) string {
	if v, ok := h.m.Load(strings.ToLower(host)); ok {
		return v.(string)
	}
	return ""
}

// tlsConfig: TLS 1.2 with ChaCha20-Poly1305 only: on GOARCH=arm Go has no assembly for AES and GHASH, ChaCha costs
// less CPU.
func tlsConfig() *tls.Config {
	return &tls.Config{
		MinVersion: tls.VersionTLS12,
		MaxVersion: tls.VersionTLS12,
		CipherSuites: []uint16{
			tls.TLS_ECDHE_RSA_WITH_CHACHA20_POLY1305_SHA256,
			tls.TLS_ECDHE_ECDSA_WITH_CHACHA20_POLY1305_SHA256,
		},
	}
}

// newClient: an HTTP client to the https links. dns ("ip:53", "" none) - the DNS server of the resolver of Go
// (an Android box has no /etc/resolv.conf); hosts - the IPs to dial first.
func newClient(dns string, hosts *hostMap) *http.Client {
	dialer := &net.Dialer{Timeout: 10 * time.Second, KeepAlive: 30 * time.Second}
	if dns != "" {
		dialer.Resolver = &net.Resolver{
			PreferGo: true,
			Dial: func(ctx context.Context, network, _ string) (net.Conn, error) {
				d := net.Dialer{Timeout: 5 * time.Second}
				return d.DialContext(ctx, network, dns)
			},
		}
	}
	tr := &http.Transport{
		DialContext: func(ctx context.Context, network, addr string) (net.Conn, error) {
			host, port, err := net.SplitHostPort(addr)
			if err == nil {
				if ip := hosts.get(host); ip != "" {
					if c, err := dialer.DialContext(ctx, network, net.JoinHostPort(ip, port)); err == nil {
						return c, nil
					}
				}
			}
			return dialer.DialContext(ctx, network, addr)
		},
		TLSClientConfig:       tlsConfig(),
		TLSHandshakeTimeout:   15 * time.Second,
		ResponseHeaderTimeout: 30 * time.Second,
		IdleConnTimeout:       90 * time.Second,
		MaxIdleConnsPerHost:   4,
		// No Accept-Encoding of its own: the bytes of a range as they are.
		DisableCompression: true,
	}
	return &http.Client{Transport: tr, CheckRedirect: checkRedirect}
}

// checkRedirect: at most maxRedirects, each to https.
func checkRedirect(req *http.Request, via []*http.Request) error {
	if len(via) > maxRedirects {
		return fmt.Errorf("over %d redirects", maxRedirects)
	}
	if req.URL.Scheme != "https" {
		return fmt.Errorf("redirect to %s, not https", req.URL.Scheme)
	}
	return nil
}

// hostAllowed: host is one of allow or a subdomain of one.
func hostAllowed(host string, allow []string) bool {
	host = strings.ToLower(strings.TrimSuffix(host, "."))
	for _, d := range allow {
		d = strings.ToLower(strings.TrimSpace(d))
		if d != "" && (host == d || strings.HasSuffix(host, "."+d)) {
			return true
		}
	}
	return false
}

// checkLink: an https URL of an allowed host, no user or password.
func checkLink(link string, allow []string) (*url.URL, error) {
	u, err := url.Parse(link)
	if err != nil {
		return nil, errors.New("not a URL")
	}
	if u.Scheme != "https" {
		return nil, fmt.Errorf("scheme %q, not https", u.Scheme)
	}
	if u.User != nil {
		return nil, errors.New("user info in the link")
	}
	if !hostAllowed(u.Hostname(), allow) {
		return nil, fmt.Errorf("host %s not allowed", u.Hostname())
	}
	return u, nil
}

// readLink: the id file <dir>/<id> -> the link (first line) and the IP of its host (second line, optional).
func readLink(dir, id string) (string, string, error) {
	if !idRe.MatchString(id) {
		return "", "", errors.New("bad id")
	}
	f, err := os.Open(filepath.Join(dir, id))
	if err != nil {
		return "", "", errors.New("no such id")
	}
	defer f.Close()
	b, err := io.ReadAll(io.LimitReader(f, maxIDFile))
	if err != nil {
		return "", "", errors.New("id file not read")
	}
	lines := strings.Split(string(b), "\n")
	link := strings.TrimSpace(lines[0])
	ip := ""
	if len(lines) > 1 {
		if p := net.ParseIP(strings.TrimSpace(lines[1])); p != nil {
			ip = p.String()
		}
	}
	return link, ip, nil
}

// suffixRange: "bytes=-N" -> N.
func suffixRange(r string) (int64, bool) {
	m := suffixRe.FindStringSubmatch(strings.TrimSpace(r))
	if m == nil {
		return 0, false
	}
	n, err := strconv.ParseInt(m[1], 10, 64)
	return n, err == nil && n > 0
}

// absRange: the last n bytes of a file of total bytes as "bytes=a-b". Real-Debrid answers "bytes=-N" with the
// start of the file (0-N), so the proxy asks for the range by its offsets.
func absRange(n, total int64) string {
	if n >= total {
		return fmt.Sprintf("bytes=0-%d", total-1)
	}
	return fmt.Sprintf("bytes=%d-%d", total-n, total-1)
}

// rangeLen: the length of a Content-Range "bytes a-b/total"; false for another one.
func rangeLen(cr string) (int64, bool) {
	m := crRe.FindStringSubmatch(strings.TrimSpace(cr))
	if m == nil {
		return 0, false
	}
	a, err1 := strconv.ParseInt(m[1], 10, 64)
	b, err2 := strconv.ParseInt(m[2], 10, 64)
	if err1 != nil || err2 != nil || b < a {
		return 0, false
	}
	return b - a + 1, true
}

// cleanErr: an error with no URL in it (the links carry tokens).
func cleanErr(err error) string {
	var ue *url.Error
	if errors.As(err, &ue) {
		err = ue.Err
	}
	return urlInText.ReplaceAllString(err.Error(), "<url>")
}

func (p *proxy) touch() { p.last.Store(int64(time.Since(procStart))) }

// idleFor: how long no request has been in progress (0 while one is).
func (p *proxy) idleFor() time.Duration {
	if p.active.Load() > 0 {
		return 0
	}
	return time.Since(procStart) - time.Duration(p.last.Load())
}

// sinceLast: how long since the last request began or ended (a request in progress counts from its start: a hung
// one is killed by the same limit, every request extends it).
func (p *proxy) sinceLast() time.Duration {
	return time.Since(procStart) - time.Duration(p.last.Load())
}

// exitAfter: why the watchdog exits the proxy: "idle ..." with no request for idle (none in progress), "no request
// for ..." since the last request for kill (a hung request too); "" - stays.
func (p *proxy) exitAfter(idle, kill time.Duration) string {
	if d := p.idleFor(); d >= idle {
		return fmt.Sprintf("idle %s", d.Round(time.Second))
	}
	if d := p.sinceLast(); d >= kill {
		return fmt.Sprintf("no request for %s", d.Round(time.Second))
	}
	return ""
}

// size: the size of link by HEAD (cached), 0 unknown.
func (p *proxy) size(ctx context.Context, link, id string) int64 {
	p.mu.Lock()
	n, ok := p.sizes[link]
	p.mu.Unlock()
	if ok {
		return n
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodHead, link, nil)
	if err != nil {
		return 0
	}
	resp, err := p.client.Do(req)
	if err != nil {
		p.logf("%s HEAD for the size: %s", short(id), cleanErr(err))
		return 0
	}
	resp.Body.Close()
	if resp.StatusCode != http.StatusOK || resp.ContentLength <= 0 {
		p.logf("%s HEAD for the size: HTTP %d, length %d", short(id), resp.StatusCode, resp.ContentLength)
		return 0
	}
	p.mu.Lock()
	p.sizes[link] = resp.ContentLength
	p.mu.Unlock()
	return resp.ContentLength
}

func short(id string) string {
	if len(id) > 6 {
		return id[:6]
	}
	return id
}

func (p *proxy) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	p.touch()
	if r.URL.Path == "/ping" {
		io.WriteString(w, "mel_proxy ok\n")
		return
	}
	p.active.Add(1)
	defer func() {
		p.touch()
		p.active.Add(-1)
	}()
	if r.Method != http.MethodGet && r.Method != http.MethodHead {
		http.Error(w, "GET or HEAD only", http.StatusMethodNotAllowed)
		return
	}
	rest, ok := strings.CutPrefix(r.URL.Path, "/s/")
	if !ok {
		http.Error(w, "not found", http.StatusNotFound)
		return
	}
	id, _, _ := strings.Cut(rest, "/")
	link, ip, err := readLink(p.dir, id)
	if err != nil {
		p.logf("%s %s: %s -> 404", short(id), r.Method, err)
		http.Error(w, err.Error(), http.StatusNotFound)
		return
	}
	u, err := checkLink(link, p.allow)
	if err != nil {
		p.logf("%s %s: %s -> 400", short(id), r.Method, err)
		http.Error(w, err.Error(), http.StatusBadRequest)
		return
	}
	if ip != "" {
		p.hosts.set(u.Hostname(), ip)
	}
	t0 := time.Now()
	rng := r.Header.Get("Range")
	up := rng
	if n, ok := suffixRange(rng); ok {
		if total := p.size(r.Context(), link, id); total > 0 {
			up = absRange(n, total)
		}
	}
	shown := fmt.Sprintf("range %q", rng)
	if up != rng {
		shown += fmt.Sprintf(" as %q", up)
	}
	p.logf("%s %s %s, host %s", short(id), r.Method, shown, u.Hostname())
	if start, whole, ok := openRange(rng); ok && p.ra != nil && r.Method == http.MethodGet && r.Header.Get("If-Range") == "" {
		p.serveRA(w, r, id, link, shown, start, whole, t0)
		return
	}
	ctx, cancel := context.WithCancel(r.Context())
	defer cancel()
	req, err := http.NewRequestWithContext(ctx, r.Method, link, nil)
	if err != nil {
		http.Error(w, "bad link", http.StatusBadRequest)
		return
	}
	if up != "" {
		req.Header.Set("Range", up)
	}
	for _, h := range fwdHeaders {
		if v := r.Header.Get(h); v != "" {
			req.Header.Set(h, v)
		}
	}
	resp, err := p.client.Do(req)
	if err != nil {
		p.logf("%s %s %s: error %s, %.2f s -> 502", short(id), r.Method, shown, cleanErr(err), time.Since(t0).Seconds())
		http.Error(w, "upstream failed", http.StatusBadGateway)
		return
	}
	defer resp.Body.Close()
	code, sent, cerr := p.relay(w, r, resp, cancel)
	p.logDone(id, r.Method, shown, code, sent, t0, tlsCipher(resp), "", cerr)
}

// stallReader: each Read of r is bounded by d: no byte from it for d cancels the upstream request (cancel) to unblock
// it. The time between Reads (a write blocked on the player, a pause) is not counted.
type stallReader struct {
	r      io.Reader
	d      time.Duration
	cancel context.CancelFunc
	t      *time.Timer
}

func (s *stallReader) Read(p []byte) (int, error) {
	if s.t == nil {
		s.t = time.AfterFunc(s.d, s.cancel)
	} else {
		s.t.Reset(s.d)
	}
	n, err := s.r.Read(p)
	s.t.Stop()
	return n, err
}

// relay: the answer resp to the player as it is (the headers of passHeaders, the type by mediaType, the body cut to
// its Content-Range). A Read of the upstream body that blocks longer than stall (defaultRA.stall) with no byte
// cancels the upstream request (cancel); a write to the player is outside Read and is not timed.
func (p *proxy) relay(w http.ResponseWriter, r *http.Request, resp *http.Response, cancel context.CancelFunc) (int, int64, error) {
	for _, h := range passHeaders {
		if v := resp.Header.Get(h); v != "" {
			w.Header().Set(h, v)
		}
	}
	// The path of the last link after the redirects.
	if ct := respType(resp); ct != "" {
		w.Header().Set("Content-Type", ct)
	}
	// Real-Debrid answers "bytes=N-N" with Content-Range N-N and the whole rest of the file: the body cut to the
	// length of its Content-Range.
	limit := int64(-1)
	if resp.StatusCode == http.StatusPartialContent {
		if n, ok := rangeLen(resp.Header.Get("Content-Range")); ok {
			limit = n
			w.Header().Set("Content-Length", strconv.FormatInt(n, 10))
		}
	}
	w.WriteHeader(resp.StatusCode)
	var sent int64
	var cerr error
	if r.Method == http.MethodGet {
		var body io.Reader = resp.Body
		if limit >= 0 {
			body = io.LimitReader(resp.Body, limit)
		}
		d := p.stall
		if d <= 0 {
			d = defaultRA.stall
		}
		sent, cerr = io.Copy(w, &stallReader{r: body, d: d, cancel: cancel})
	}
	return resp.StatusCode, sent, cerr
}

// tlsCipher: ", ChaCha20-Poly1305" of the answer resp, "" without TLS.
func tlsCipher(resp *http.Response) string {
	if resp.TLS == nil {
		return ""
	}
	return ", " + tls.CipherSuiteName(resp.TLS.CipherSuite)
}

// logDone: the one line of a request answered: method, range, HTTP code, bytes to the player, time and speed, then
// tag (hit or miss, session), cipher and note ("stopped: ..." of a write error).
func (p *proxy) logDone(id, method, shown string, code int, sent int64, t0 time.Time, cipher, tag string, cerr error) {
	secs := time.Since(t0).Seconds()
	note := ""
	if cerr != nil {
		note = ", stopped: " + cleanErr(cerr)
	}
	p.logf("%s %s %s: HTTP %d, %d bytes in %.2f s, %.2f MiB/s%s%s%s", short(id), method, shown, code, sent,
		secs, float64(sent)/1048576/max(secs, 0.001), tag, cipher, note)
}
