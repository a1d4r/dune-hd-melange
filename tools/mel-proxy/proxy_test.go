// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Aidar Garikhanov

package main

import (
	"bytes"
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
	writeID(t, dir, "abcdef0123456789", srv.URL+"/d/TOKEN/Movie.mkv?tok=1\n")
	w := get(t, p, http.MethodGet, "/s/abcdef0123456789/Movie.mkv", "bytes=-100")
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
	get(t, p, http.MethodGet, "/s/abcdef0123456789/Movie.mkv", "bytes=-200000")
	if got := strings.Join(*seen, ","); got != "HEAD ,GET bytes=99900-99999,GET bytes=0-99999" {
		t.Errorf("a second suffix range: upstream requests %q (N over the size: the whole file)", got)
	}
}

func TestSingleByteRangeCut(t *testing.T) {
	data := testData()
	srv, _ := rdServer(t, data)
	p, dir := newTestProxy(t, srv)
	writeID(t, dir, "abcdef0123456789", srv.URL+"/d/TOKEN/Movie.mkv")
	for _, a := range []int{0, 5, 99999} {
		w := get(t, p, http.MethodGet, "/s/abcdef0123456789/x.mkv", fmt.Sprintf("bytes=%d-%d", a, a))
		if w.Code != http.StatusPartialContent || w.Body.Len() != 1 || w.Body.Bytes()[0] != data[a] ||
			w.Header().Get("Content-Length") != "1" {
			t.Errorf("bytes=%d-%d: HTTP %d, %d bytes, Content-Length %q; want 1 byte", a, a, w.Code, w.Body.Len(),
				w.Header().Get("Content-Length"))
		}
	}
	w := get(t, p, http.MethodGet, "/s/abcdef0123456789/x.mkv", "bytes=10-19")
	if w.Code != http.StatusPartialContent || !bytes.Equal(w.Body.Bytes(), data[10:20]) {
		t.Errorf("bytes=10-19: HTTP %d, %d bytes", w.Code, w.Body.Len())
	}
}

func TestHeadersAndHead(t *testing.T) {
	data := testData()
	srv, _ := rdServer(t, data)
	p, dir := newTestProxy(t, srv)
	writeID(t, dir, "abcdef0123456789", srv.URL+"/d/TOKEN/Movie.mkv")
	w := get(t, p, http.MethodHead, "/s/abcdef0123456789/x.mkv", "")
	if w.Code != http.StatusOK || w.Body.Len() != 0 || w.Header().Get("Content-Length") != "100000" {
		t.Errorf("HEAD: HTTP %d, %d bytes, Content-Length %q", w.Code, w.Body.Len(), w.Header().Get("Content-Length"))
	}
	if w.Header().Get("ETag") != `"e1"` || w.Header().Get("Accept-Ranges") != "bytes" ||
		w.Header().Get("Content-Type") != "video/x-matroska" || w.Header().Get("X-Secret") != "" {
		t.Errorf("headers %v", w.Header())
	}
	w = get(t, p, http.MethodPost, "/s/abcdef0123456789/x.mkv", "")
	if w.Code != http.StatusMethodNotAllowed {
		t.Errorf("POST: HTTP %d", w.Code)
	}
}

func TestRefused(t *testing.T) {
	srv, seen := rdServer(t, testData())
	p, dir := newTestProxy(t, srv)
	u, _ := url.Parse(srv.URL)
	writeID(t, dir, "otherhost0000001", "https://example.org/d/TOKEN/x.mkv")
	writeID(t, dir, "plainhttp0000001", "http://"+u.Host+"/d/TOKEN/x.mkv")
	writeID(t, dir, "lookalike0000001", "https://127.0.0.1.example.org/d/TOKEN/x.mkv")
	writeID(t, dir, "userinfo00000001", "https://u:p@"+u.Host+"/d/TOKEN/x.mkv")
	for _, id := range []string{"otherhost0000001", "plainhttp0000001", "lookalike0000001", "userinfo00000001"} {
		if w := get(t, p, http.MethodGet, "/s/"+id+"/x.mkv", ""); w.Code != http.StatusBadRequest {
			t.Errorf("%s: HTTP %d, want 400", id, w.Code)
		}
	}
	for _, path := range []string{"/s/nosuchid00000001/x.mkv", "/s/..%2F..%2Fetc%2Fpasswd/x", "/s/short/x", "/x", "/s/"} {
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
	writeID(t, dir, "redirok000000001", redir.URL+"/ok")
	writeID(t, dir, "redirhttp0000001", redir.URL+"/http")
	writeID(t, dir, "redirloop0000001", redir.URL+"/loop")
	if w := get(t, p, http.MethodGet, "/s/redirok000000001/x.mkv", "bytes=0-9"); w.Code != http.StatusPartialContent ||
		!bytes.Equal(w.Body.Bytes(), data[:10]) {
		t.Errorf("a redirect to https: HTTP %d, %d bytes", w.Code, w.Body.Len())
	}
	if w := get(t, p, http.MethodGet, "/s/redirhttp0000001/x.mkv", ""); w.Code != http.StatusBadGateway {
		t.Errorf("a redirect to http: HTTP %d, want 502", w.Code)
	}
	hops = 0
	if w := get(t, p, http.MethodGet, "/s/redirloop0000001/x.mkv", ""); w.Code != http.StatusBadGateway || hops != 6 {
		t.Errorf("redirects in a loop: HTTP %d after %d requests, want 502 after 6", w.Code, hops)
	}
}

func TestIDFile(t *testing.T) {
	dir := t.TempDir()
	writeID(t, dir, "abcdef0123456789", "https://a.real-debrid.com/d/X/y.mkv\n192.0.2.7\n")
	writeID(t, dir, "abcdef0123456780", "https://a.real-debrid.com/d/X/y.mkv\nnot an ip\n")
	link, ip, err := readLink(dir, "abcdef0123456789")
	if err != nil || link != "https://a.real-debrid.com/d/X/y.mkv" || ip != "192.0.2.7" {
		t.Errorf("readLink: %q %q %v", link, ip, err)
	}
	if _, ip, _ := readLink(dir, "abcdef0123456780"); ip != "" {
		t.Errorf("a bad IP line: %q, want none", ip)
	}
	for _, id := range []string{"../abcdef0123456789", "abc", "abcdef01234567/89", ""} {
		if _, _, err := readLink(dir, id); err == nil {
			t.Errorf("readLink(%q): no error", id)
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

// A server silent after the headers: the selftest stops at its limit with what it read.
func TestSelftestSilentServer(t *testing.T) {
	done := make(chan struct{})
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Length", "1000000")
		w.Write([]byte("abc"))
		w.(http.Flusher).Flush()
		select {
		case <-done:
		case <-r.Context().Done():
		}
	}))
	defer srv.Close()
	defer close(done)
	u, _ := url.Parse(srv.URL)
	limit := 500 * time.Millisecond
	t0 := time.Now()
	rc := selftest(srv.Client(), srv.URL+"/a.mkv", []string{u.Hostname()}, 0, limit, "aes")
	if d := time.Since(t0); d > limit+time.Second {
		t.Errorf("selftest took %s, limit %s", d, limit)
	}
	if rc != 0 {
		t.Errorf("selftest rc %d, want 0 (3 bytes read)", rc)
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
		{"ctredir000000001", "/go", "video/x-matroska"},
		{"ctmp400000000001", "/file/clip.mp4", "video/mp4"},
		{"ctiso00000000001", "/file/disc.iso", "application/force-download"},
		{"cttorbox00000001", "/dld/0b1c2d3e-uuid?token=T", "video/x-matroska"},
	} {
		writeID(t, dir, c.id, srv.URL+c.path)
		w := get(t, p, http.MethodGet, "/s/"+c.id+"/x", "")
		if w.Code != http.StatusOK || w.Header().Get("Content-Type") != c.want || w.Header().Get("Content-Disposition") != "" {
			t.Errorf("%s: HTTP %d, Content-Type %q, Content-Disposition %q, want %q", c.path, w.Code,
				w.Header().Get("Content-Type"), w.Header().Get("Content-Disposition"), c.want)
		}
	}
}
