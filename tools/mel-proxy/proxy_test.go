// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Aidar Garikhanov

package main

import (
	"bytes"
	"context"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"testing"
	"time"
)

const testID = "0123456789abcdef0123456789abcdef"

// A file served the way Real-Debrid does it (09.12.2026): "bytes=-N" -> the start of the file 0-N, "bytes=N-N" ->
// Content-Range N-N with the whole rest of the file as the body; other ranges right.
func rdServer(t *testing.T, data []byte) (*httptest.Server, *[]string) {
	var seen []string
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		total := int64(len(data))
		rng := r.Header.Get("Range")
		seen = append(seen, r.Method+" "+rng)
		w.Header().Set("Content-Type", "video/x-matroska")
		w.Header().Set("Accept-Ranges", "bytes")
		w.Header().Set("ETag", `"e1"`)
		w.Header().Set("X-Secret", "no")
		if rng == "" {
			w.Header().Set("Content-Length", strconv.FormatInt(total, 10))
			if r.Method == http.MethodGet {
				w.Write(data)
			}
			return
		}
		var a, b int64
		if n, ok := suffixRange(rng); ok {
			a, b = 0, n // the bug: the start of the file
		} else if _, err := fmt.Sscanf(rng, "bytes=%d-%d", &a, &b); err == nil {
			if a == b { // the bug: the rest of the file as the body
				w.Header().Set("Content-Range", fmt.Sprintf("bytes %d-%d/%d", a, b, total))
				w.Header().Set("Content-Length", strconv.FormatInt(total-a, 10))
				w.WriteHeader(http.StatusPartialContent)
				w.Write(data[a:])
				return
			}
		} else {
			http.Error(w, "bad range", http.StatusRequestedRangeNotSatisfiable)
			return
		}
		w.Header().Set("Content-Range", fmt.Sprintf("bytes %d-%d/%d", a, b, total))
		w.Header().Set("Content-Length", strconv.FormatInt(b-a+1, 10))
		w.WriteHeader(http.StatusPartialContent)
		w.Write(data[a : b+1])
	}))
	t.Cleanup(srv.Close)
	return srv, &seen
}

func testData() []byte {
	b := make([]byte, 100000)
	for i := range b {
		b[i] = byte(i * 7)
	}
	return b
}

// newTestProxy: a proxy to srv (its TLS client), allowing 127.0.0.1, with id files in a temporary folder.
func newTestProxy(t *testing.T, srv *httptest.Server) (*proxy, string) {
	dir := t.TempDir()
	c := srv.Client()
	c.CheckRedirect = checkRedirect
	var logs []string
	p := &proxy{dir: dir, allow: []string{"127.0.0.1"}, client: c, hosts: &hostMap{}, sizes: map[string]int64{},
		logf: func(f string, a ...any) { logs = append(logs, fmt.Sprintf(f, a...)) }}
	t.Cleanup(func() {
		for _, l := range logs {
			if strings.Contains(l, "/d/") || strings.Contains(l, "tok") {
				t.Errorf("a link in the log: %s", l)
			}
		}
	})
	return p, dir
}

func writeID(t *testing.T, dir, id, body string) {
	if err := os.WriteFile(filepath.Join(dir, id), []byte(body), 0o600); err != nil {
		t.Fatal(err)
	}
}

func get(t *testing.T, p *proxy, method, path, rng string) *httptest.ResponseRecorder {
	req := httptest.NewRequest(method, "http://127.0.0.1:8977"+path, nil)
	if rng != "" {
		req.Header.Set("Range", rng)
	}
	w := httptest.NewRecorder()
	p.ServeHTTP(w, req)
	return w
}

func TestSuffixRangeFixed(t *testing.T) {
	data := testData()
	srv, seen := rdServer(t, data)
	p, dir := newTestProxy(t, srv)
	writeID(t, dir, testID, srv.URL+"/d/TOKEN/Movie.mkv?tok=1\n")
	w := get(t, p, http.MethodGet, "/s/"+testID+"/Movie.mkv", "bytes=-100")
	if w.Code != http.StatusPartialContent || !bytes.Equal(w.Body.Bytes(), data[len(data)-100:]) {
		t.Fatalf("bytes=-100: HTTP %d, %d bytes, want the last 100", w.Code, w.Body.Len())
	}
	if cr := w.Header().Get("Content-Range"); cr != "bytes 99900-99999/100000" {
		t.Errorf("Content-Range %q", cr)
	}
	if got := strings.Join(*seen, ","); got != "HEAD ,GET bytes=99900-99999" {
		t.Errorf("upstream requests %q", got)
	}
	// The size cached: one HEAD per link.
	get(t, p, http.MethodGet, "/s/"+testID+"/Movie.mkv", "bytes=-200000")
	if got := strings.Join(*seen, ","); got != "HEAD ,GET bytes=99900-99999,GET bytes=0-99999" {
		t.Errorf("a second suffix range: upstream requests %q (N over the size: the whole file)", got)
	}
}

func TestSingleByteRangeCut(t *testing.T) {
	data := testData()
	srv, _ := rdServer(t, data)
	p, dir := newTestProxy(t, srv)
	writeID(t, dir, testID, srv.URL+"/d/TOKEN/Movie.mkv")
	for _, a := range []int{0, 5, 99999} {
		w := get(t, p, http.MethodGet, "/s/"+testID+"/x.mkv", fmt.Sprintf("bytes=%d-%d", a, a))
		if w.Code != http.StatusPartialContent || w.Body.Len() != 1 || w.Body.Bytes()[0] != data[a] ||
			w.Header().Get("Content-Length") != "1" {
			t.Errorf("bytes=%d-%d: HTTP %d, %d bytes, Content-Length %q; want 1 byte", a, a, w.Code, w.Body.Len(),
				w.Header().Get("Content-Length"))
		}
	}
	w := get(t, p, http.MethodGet, "/s/"+testID+"/x.mkv", "bytes=10-19")
	if w.Code != http.StatusPartialContent || !bytes.Equal(w.Body.Bytes(), data[10:20]) {
		t.Errorf("bytes=10-19: HTTP %d, %d bytes", w.Code, w.Body.Len())
	}
}

func TestHeadersAndHead(t *testing.T) {
	data := testData()
	srv, _ := rdServer(t, data)
	p, dir := newTestProxy(t, srv)
	writeID(t, dir, testID, srv.URL+"/d/TOKEN/Movie.mkv")
	w := get(t, p, http.MethodHead, "/s/"+testID+"/x.mkv", "")
	if w.Code != http.StatusOK || w.Body.Len() != 0 || w.Header().Get("Content-Length") != "100000" {
		t.Errorf("HEAD: HTTP %d, %d bytes, Content-Length %q", w.Code, w.Body.Len(), w.Header().Get("Content-Length"))
	}
	if w.Header().Get("ETag") != `"e1"` || w.Header().Get("Accept-Ranges") != "bytes" ||
		w.Header().Get("Content-Type") != "video/x-matroska" || w.Header().Get("X-Secret") != "" {
		t.Errorf("headers %v", w.Header())
	}
	w = get(t, p, http.MethodPost, "/s/"+testID+"/x.mkv", "")
	if w.Code != http.StatusMethodNotAllowed {
		t.Errorf("POST: HTTP %d", w.Code)
	}
}

func TestRefused(t *testing.T) {
	srv, seen := rdServer(t, testData())
	p, dir := newTestProxy(t, srv)
	u, _ := url.Parse(srv.URL)
	writeID(t, dir, "00000000000000000000000000000001", "https://example.org/d/TOKEN/x.mkv")
	writeID(t, dir, "00000000000000000000000000000002", "http://"+u.Host+"/d/TOKEN/x.mkv")
	writeID(t, dir, "00000000000000000000000000000003", "https://127.0.0.1.example.org/d/TOKEN/x.mkv")
	writeID(t, dir, "00000000000000000000000000000004", "https://u:p@"+u.Host+"/d/TOKEN/x.mkv")
	for _, id := range []string{"00000000000000000000000000000001", "00000000000000000000000000000002", "00000000000000000000000000000003", "00000000000000000000000000000004"} {
		if w := get(t, p, http.MethodGet, "/s/"+id+"/x.mkv", ""); w.Code != http.StatusBadRequest {
			t.Errorf("%s: HTTP %d, want 400", id, w.Code)
		}
	}
	for _, path := range []string{"/s/00000000000000000000000000000005/x.mkv", "/s/..%2F..%2Fetc%2Fpasswd/x", "/s/short/x", "/x", "/s/"} {
		if w := get(t, p, http.MethodGet, path, ""); w.Code != http.StatusNotFound {
			t.Errorf("%s: HTTP %d, want 404", path, w.Code)
		}
	}
	if len(*seen) != 0 {
		t.Errorf("upstream asked: %v", *seen)
	}
}

func TestRedirects(t *testing.T) {
	data := testData()
	srv, _ := rdServer(t, data)
	var hops int
	redir := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		hops++
		switch r.URL.Path {
		case "/ok":
			http.Redirect(w, r, srv.URL+"/d/TOKEN/x.mkv", http.StatusFound)
		case "/http":
			http.Redirect(w, r, "http://127.0.0.1:1/x.mkv", http.StatusFound)
		default: // /loop
			http.Redirect(w, r, "/loop", http.StatusFound)
		}
	}))
	t.Cleanup(redir.Close)
	p, dir := newTestProxy(t, srv)
	// Both test servers trust the same certificate of httptest.
	writeID(t, dir, "00000000000000000000000000000021", redir.URL+"/ok")
	writeID(t, dir, "00000000000000000000000000000022", redir.URL+"/http")
	writeID(t, dir, "00000000000000000000000000000023", redir.URL+"/loop")
	if w := get(t, p, http.MethodGet, "/s/00000000000000000000000000000021/x.mkv", "bytes=0-9"); w.Code != http.StatusPartialContent ||
		!bytes.Equal(w.Body.Bytes(), data[:10]) {
		t.Errorf("a redirect to https: HTTP %d, %d bytes", w.Code, w.Body.Len())
	}
	if w := get(t, p, http.MethodGet, "/s/00000000000000000000000000000022/x.mkv", ""); w.Code != http.StatusBadGateway {
		t.Errorf("a redirect to http: HTTP %d, want 502", w.Code)
	}
	hops = 0
	if w := get(t, p, http.MethodGet, "/s/00000000000000000000000000000023/x.mkv", ""); w.Code != http.StatusBadGateway || hops != 6 {
		t.Errorf("redirects in a loop: HTTP %d after %d requests, want 502 after 6", w.Code, hops)
	}
}

func TestIDFile(t *testing.T) {
	dir := t.TempDir()
	writeID(t, dir, testID, "https://a.real-debrid.com/d/X/y.mkv\n192.0.2.7\n")
	writeID(t, dir, "abcdef0123456780abcdef0123456780", "https://a.real-debrid.com/d/X/y.mkv\nnot an ip\n")
	link, ip, err := readLink(dir, testID)
	if err != nil || link != "https://a.real-debrid.com/d/X/y.mkv" || ip != "192.0.2.7" {
		t.Errorf("readLink: %q %q %v", link, ip, err)
	}
	if _, ip, _ := readLink(dir, "abcdef0123456780abcdef0123456780"); ip != "" {
		t.Errorf("a bad IP line: %q, want none", ip)
	}
	for _, id := range []string{"abcdef0123456789", testID + "a", testID[:31], testID + "_"} {
		writeID(t, dir, id, "https://a.real-debrid.com/d/X/y.mkv")
	}
	for _, id := range []string{"../" + testID, "abc", "abcdef01234567/89", "", "abcdef0123456789",
		strings.ToUpper(testID), testID + "a", testID[:31], testID + "_"} {
		if _, _, err := readLink(dir, id); err == nil || err.Error() != "bad id" {
			t.Errorf("readLink(%q): %v, want bad id", id, err)
		}
	}
}

func TestHostAllowed(t *testing.T) {
	allow := []string{"real-debrid.com", "tb-cdn.st", " torbox.app"}
	for h, want := range map[string]bool{
		"real-debrid.com": true, "23-4.download.real-debrid.com": true, "STORE-1.TB-CDN.ST": true, "torbox.app.": true,
		"evilreal-debrid.com": false, "real-debrid.com.example.org": false, "example.org": false, "": false,
	} {
		if hostAllowed(h, allow) != want {
			t.Errorf("hostAllowed(%q) != %v", h, want)
		}
	}
}

func TestRanges(t *testing.T) {
	if n, ok := suffixRange("bytes=-65536"); !ok || n != 65536 {
		t.Errorf("suffixRange: %d %v", n, ok)
	}
	for _, r := range []string{"bytes=0-", "bytes=-0", "bytes=-1,-2", "bytes=1-2", ""} {
		if _, ok := suffixRange(r); ok {
			t.Errorf("suffixRange(%q) ok", r)
		}
	}
	if got := absRange(65536, 5992158443); got != "bytes=5992092907-5992158442" {
		t.Errorf("absRange: %s", got)
	}
	if got := absRange(10, 5); got != "bytes=0-4" {
		t.Errorf("absRange over the size: %s", got)
	}
	if n, ok := rangeLen("bytes 5-5/100"); !ok || n != 1 {
		t.Errorf("rangeLen: %d %v", n, ok)
	}
	if n, ok := rangeLen("bytes 0-99/*"); !ok || n != 100 {
		t.Errorf("rangeLen of */: %d %v", n, ok)
	}
	for _, cr := range []string{"bytes 9-5/100", "bytes */100", "items 0-1/2", ""} {
		if _, ok := rangeLen(cr); ok {
			t.Errorf("rangeLen(%q) ok", cr)
		}
	}
}

func TestCleanErr(t *testing.T) {
	err := &url.Error{Op: "Get", URL: "https://x.example/d/TOKEN?token=abc", Err: io.ErrUnexpectedEOF}
	if got := cleanErr(err); strings.Contains(got, "TOKEN") || got != io.ErrUnexpectedEOF.Error() {
		t.Errorf("cleanErr: %q", got)
	}
	if got := cleanErr(fmt.Errorf("lost https://x.example/a?token=abc here")); got != "lost <url> here" {
		t.Errorf("cleanErr of a text: %q", got)
	}
}

func TestPingAndIdle(t *testing.T) {
	p := &proxy{hosts: &hostMap{}, sizes: map[string]int64{}, logf: func(string, ...any) {}}
	w := get(t, p, http.MethodGet, "/ping", "")
	if w.Code != http.StatusOK || w.Body.String() != "mel_proxy ok\n" {
		t.Errorf("/ping: HTTP %d %q", w.Code, w.Body.String())
	}
	if p.idleFor() > 1e9 {
		t.Errorf("idle right after a ping: %s", p.idleFor())
	}
	p.active.Store(1)
	if p.idleFor() != 0 {
		t.Errorf("idle with a request in progress")
	}
}

// A request touches p.last at its start and at its end: the kill timer counts from where the request ended, not
// from its start.
func TestTouchAtRequestEnd(t *testing.T) {
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		time.Sleep(200 * time.Millisecond)
		w.Header().Set("Content-Type", "video/x-matroska")
		io.WriteString(w, "data")
	}))
	t.Cleanup(srv.Close)
	p, dir := newTestProxy(t, srv)
	writeID(t, dir, testID, srv.URL+"/d/TOKEN/x.mkv")
	if w := get(t, p, http.MethodGet, "/s/"+testID+"/x.mkv", ""); w.Code != http.StatusOK {
		t.Fatalf("HTTP %d", w.Code)
	}
	if d := p.sinceLast(); d > 100*time.Millisecond {
		t.Errorf("sinceLast %s after a 200 ms request, want ~0: the end of the request touches p.last", d)
	}
}

type stallTestReader struct {
	first bool
	block chan struct{}
}

func (r *stallTestReader) Read(p []byte) (int, error) {
	if !r.first {
		r.first = true
		p[0] = 'a'
		return 1, nil
	}
	<-r.block
	return 0, io.EOF
}

// stallReader: one timer for the whole reader; a pause between Reads longer than d does not cancel, while a Read
// with no upstream byte for d does.
func TestStallReaderPauseBetweenReads(t *testing.T) {
	ctx, cancel := context.WithCancel(context.Background())
	defer cancel()
	r := &stallTestReader{block: make(chan struct{})}
	s := &stallReader{r: r, d: 50 * time.Millisecond, cancel: cancel}
	p := make([]byte, 1)
	if n, err := s.Read(p); n != 1 || err != nil || p[0] != 'a' {
		t.Fatalf("first Read: %d %q %v", n, p, err)
	}
	time.Sleep(3 * s.d)
	if ctx.Err() != nil {
		t.Fatalf("a pause between Reads canceled the request: %v", ctx.Err())
	}
	t0 := time.Now()
	done := make(chan error, 1)
	go func() {
		_, err := s.Read(p)
		done <- err
	}()
	select {
	case <-ctx.Done():
		if dt := time.Since(t0); dt < s.d/2 {
			t.Errorf("a Read blocked for %s canceled, want ~%s", dt, s.d)
		}
	case <-time.After(time.Second):
		t.Error("a Read blocked with no byte from upstream did not cancel")
	}
	close(r.block)
	if err := <-done; err != io.EOF {
		t.Errorf("blocked Read: %v, want EOF after release", err)
	}
}

// relay: an upstream body that sends some bytes and goes silent cancels its request after the stall (a hung relay
// must not hold the player); the bytes already received stay delivered.
func TestRelayStall(t *testing.T) {
	const partial = "hello"
	upstreamGone := make(chan struct{}, 1)
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "video/x-matroska")
		w.Header().Set("Content-Length", "1000000")
		w.WriteHeader(http.StatusOK)
		io.WriteString(w, partial)
		w.(http.Flusher).Flush()
		<-r.Context().Done()
		upstreamGone <- struct{}{}
	}))
	t.Cleanup(srv.Close)
	p, dir := newTestProxy(t, srv)
	p.stall = 150 * time.Millisecond
	writeID(t, dir, testID, srv.URL+"/d/TOKEN/x.mkv")
	ps := httptest.NewServer(p)
	t.Cleanup(ps.Close)
	ctx, cancel := context.WithTimeout(context.Background(), 2*time.Second)
	defer cancel()
	req, _ := http.NewRequestWithContext(ctx, http.MethodGet, ps.URL+"/s/"+testID+"/x.mkv", nil)
	// A closed Range goes through relay, not a read-ahead session.
	req.Header.Set("Range", "bytes=0-999999")
	t0 := time.Now()
	resp, err := http.DefaultClient.Do(req)
	if err != nil {
		if ctx.Err() != nil {
			t.Fatalf("relay did not cut a stalled upstream in %s: %v", time.Since(t0), err)
		}
		t.Fatal(err)
	}
	b, _ := io.ReadAll(resp.Body)
	resp.Body.Close()
	dt := time.Since(t0)
	if string(b) != partial {
		t.Errorf("body %q, want %q", b, partial)
	}
	if dt > time.Second {
		t.Errorf("relay took %s, want ~150 ms stall", dt)
	}
	select {
	case <-upstreamGone:
	case <-time.After(time.Second):
		t.Error("upstream request not canceled")
	}
}

func TestMediaType(t *testing.T) {
	const tb = `attachment; filename="Movie.2011.2160p.mkv"; filename*=UTF-8''Movie.2011.2160p.mkv`
	for _, c := range []struct{ ct, link, cd, want string }{
		{"application/force-download", "https://x.example/f/a.mkv", "attachment", "video/x-matroska"},
		{"application/octet-stream", "https://x.example/f/A.MP4", "", "video/mp4"},
		{"", "https://x.example/f/a.m2ts?x=1", "", "video/mp2t"},
		{"video/mp4", "https://x.example/f/a.mkv", "", "video/mp4"},
		{"audio/flac", "https://x.example/f/a.mkv", "", "audio/flac"},
		{"application/force-download", "https://x.example/f/a.iso", "", "application/force-download"},
		{"application/octet-stream", "https://x.example/f/noext", "", "application/octet-stream"},
		// TorBox (10.12.2026): no extension in the path, the name of the file in Content-Disposition.
		{"application/octet-stream", "https://x.example/dld/0a1b2c3d-4e5f?token=T", tb, "video/x-matroska"},
		{"application/octet-stream", "https://x.example/dld/0a1b2c3d-4e5f", `attachment; filename*=UTF-8''%D0%A4%D0%B8%D0%BB%D1%8C%D0%BC.MP4`, "video/mp4"},
		{"application/octet-stream", "https://x.example/dld/0a1b2c3d-4e5f", `attachment; filename="a.mkv"`, "video/x-matroska"},
		{"application/octet-stream", "https://x.example/dld/0a1b2c3d-4e5f", `attachment; filename="disc.iso"`, "application/octet-stream"},
		{"application/octet-stream", "https://x.example/dld/0a1b2c3d-4e5f", `attachment; filename=`, "application/octet-stream"},
		{"application/octet-stream", "https://x.example/f/a.mp4", `attachment; filename="a.mkv"`, "video/mp4"},
		{"video/webm", "https://x.example/dld/0a1b2c3d-4e5f", tb, "video/webm"},
	} {
		u, _ := url.Parse(c.link)
		if got := mediaType(c.ct, u, c.cd); got != c.want {
			t.Errorf("mediaType(%q, %s, %q) = %q, want %q", c.ct, c.link, c.cd, got, c.want)
		}
	}
}

// The type by the extension of the last link after a redirect, the way Real-Debrid answers (force-download).
func TestContentTypeFixed(t *testing.T) {
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch r.URL.Path {
		case "/go":
			http.Redirect(w, r, "/file/Movie.MKV", http.StatusFound)
			return
		case "/file/Movie.MKV", "/file/disc.iso":
			w.Header().Set("Content-Type", "application/force-download")
		case "/file/clip.mp4":
			w.Header().Set("Content-Type", "video/mp4")
		case "/dld/0b1c2d3e-uuid":
			w.Header().Set("Content-Type", "application/octet-stream")
			w.Header().Set("Content-Disposition", `attachment; filename="Movie.mkv"; filename*=UTF-8''Movie.mkv`)
			io.WriteString(w, "data")
			return
		}
		w.Header().Set("Content-Disposition", "attachment")
		io.WriteString(w, "data")
	}))
	t.Cleanup(srv.Close)
	p, dir := newTestProxy(t, srv)
	for _, c := range []struct{ id, path, want string }{
		{"00000000000000000000000000000031", "/go", "video/x-matroska"},
		{"00000000000000000000000000000032", "/file/clip.mp4", "video/mp4"},
		{"00000000000000000000000000000033", "/file/disc.iso", "application/force-download"},
		{"00000000000000000000000000000034", "/dld/0b1c2d3e-uuid?token=T", "video/x-matroska"},
	} {
		writeID(t, dir, c.id, srv.URL+c.path)
		w := get(t, p, http.MethodGet, "/s/"+c.id+"/x", "")
		if w.Code != http.StatusOK || w.Header().Get("Content-Type") != c.want || w.Header().Get("Content-Disposition") != "" {
			t.Errorf("%s: HTTP %d, Content-Type %q, Content-Disposition %q, want %q", c.path, w.Code,
				w.Header().Get("Content-Type"), w.Header().Get("Content-Disposition"), c.want)
		}
	}
}
