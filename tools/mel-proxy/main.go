// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Aidar Garikhanov

// mel_proxy: a local http -> https proxy for the player of Dune HD boxes on Realtek (rtd* firmware, Android 7 and 9),
// which plays http files but not https ones. Melange writes the https link of Debrid to the id file <dir>/<id> and
// gives the player http://127.0.0.1:<port>/s/<id>/<name>; the link (and its token) is never in the address or the log.
//
// Build for the box (32-bit userland, armv7):
//
//	CGO_ENABLED=0 GOOS=linux GOARCH=arm GOARM=7 go build -trimpath -ldflags='-s -w'
//
// Without cgo Go does not see the DNS of Android (no /etc/resolv.conf): -dns ip:53. The roots of TLS: SSL_CERT_FILE
// (the CA bundle of the firmware). TLS: 1.2 with ChaCha20-Poly1305 only (tlsConfig).
package main

import (
	"flag"
	"fmt"
	"net"
	"net/http"
	"os"
	"path/filepath"
	"runtime"
	"runtime/debug"
	"strconv"
	"strings"
	"time"
)

func logf(format string, args ...any) {
	fmt.Fprintf(os.Stderr, "%s mel_proxy: %s\n", time.Now().UTC().Format("2006-01-02 15:04:05.000"),
		fmt.Sprintf(format, args...))
}

func main() {
	hosts := &hostMap{}
	listen := flag.String("l", "127.0.0.1:8977", "listen address, 127.0.0.1 only")
	dir := flag.String("dir", ".", "folder of the id files")
	allow := flag.String("allow", "real-debrid.com,tb-cdn.st,torbox.app", "hosts the links may point to, with their subdomains")
	dns := flag.String("dns", "", "DNS server ip:53 (else /etc/resolv.conf)")
	idle := flag.Duration("idle", 5*time.Minute, "exit after this long with no request")
	kill := flag.Duration("kill", 24*time.Hour, "exit after this long since the last request (a hung request too)")
	flag.Parse()
	if *dns != "" {
		if _, _, err := net.SplitHostPort(*dns); err != nil {
			fmt.Fprintln(os.Stderr, "-dns: want ip:port")
			os.Exit(2)
		}
	}
	list := strings.Split(*allow, ",")
	client := newClient(*dns, hosts)
	host, _, err := net.SplitHostPort(*listen)
	if err != nil || (host != "127.0.0.1" && host != "localhost") {
		fmt.Fprintln(os.Stderr, "-l: 127.0.0.1:<port> only")
		os.Exit(2)
	}
	ln, err := net.Listen("tcp", *listen)
	if err != nil {
		logf("listen %s: %v", *listen, err)
		os.Exit(1)
	}
	// The pid file for proxy.php (MEL_PX_PID): it stops a hung proxy (no /ping) that still holds the port before a new
	// start. After net.Listen: a proxy that cannot bind must not overwrite the pid of the old one.
	if path, err := writePID(*dir); err != nil {
		logf("pid file %s: %v", path, err)
	}
	// The heap of Go grows to twice what is live (GOGC 100): up to ~100 MiB of RSS for the 48 MiB of read-ahead.
	debug.SetMemoryLimit(memLimit)
	p := &proxy{dir: *dir, allow: list, client: client, hosts: hosts, logf: logf, sizes: map[string]int64{},
		ra: newReadAhead(defaultRA, logf)}
	p.touch()
	logf("start: %s, mode chacha, dns %s, idle %s, roots %s, %s %s/%s, read-ahead %d MiB, back %d MiB, memory %d MiB, Go limit %d MiB",
		*listen, orNone(*dns), *idle, roots(), runtime.Version(), runtime.GOOS, runtime.GOARCH,
		defaultRA.ahead>>20, defaultRA.back>>20, defaultRA.limit>>20, memLimit>>20)
	go func() {
		tick := min(max(*idle/10, 100*time.Millisecond), 15*time.Second)
		for range time.Tick(tick) {
			if why := p.exitAfter(*idle, *kill); why != "" {
				logf("%s: exit", why)
				os.Exit(0)
			}
		}
	}()
	srv := &http.Server{Handler: p, ReadHeaderTimeout: 10 * time.Second}
	logf("stopped: %v", srv.Serve(ln))
	os.Exit(1)
}

func orNone(s string) string {
	if s == "" {
		return "none"
	}
	return s
}

// writePID: <dir>/proxy.pid (0600) with the pid of this process, the file proxy.php reads to stop a hung proxy
// (MEL_PX_PID there).
func writePID(dir string) (string, error) {
	path := filepath.Join(dir, "proxy.pid")
	return path, os.WriteFile(path, []byte(strconv.Itoa(os.Getpid())+"\n"), 0600)
}

// roots: what SSL_CERT_FILE is (the only roots of Go on GOOS=linux of an Android box).
func roots() string {
	f := os.Getenv("SSL_CERT_FILE")
	if f == "" {
		return "SSL_CERT_FILE not set"
	}
	st, err := os.Stat(f)
	if err != nil {
		return "SSL_CERT_FILE missing"
	}
	return fmt.Sprintf("SSL_CERT_FILE %d bytes", st.Size())
}

// memLimit: the soft memory limit of Go, the read-ahead (defaultRA.limit) and some room.
const memLimit = 72 << 20

// rss: the resident memory of this process ("-" where there is no /proc).
func rss() string {
	b, err := os.ReadFile("/proc/self/statm")
	f := strings.Fields(string(b))
	if err != nil || len(f) < 2 {
		return "-"
	}
	n, err := strconv.ParseInt(f[1], 10, 64)
	if err != nil {
		return "-"
	}
	return fmt.Sprintf("%.1f MiB", float64(n*int64(os.Getpagesize()))/1048576)
}
