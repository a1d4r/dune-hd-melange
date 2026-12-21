// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Aidar Garikhanov

package main

import (
	"context"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"testing"
	"time"
)

// lastAgo: p.last as if the last request was ago ago (p.touch then the offset back: an offset from the start of the
// process now, UnixNano of the wall clock before).
func lastAgo(p *proxy, ago time.Duration) {
	p.touch()
	p.last.Add(-int64(ago))
}

// The kill runs from the last request, not the start: requests extend it; a hung one does not.
func TestKillFromLastRequest(t *testing.T) {
	p := &proxy{hosts: &hostMap{}, sizes: map[string]int64{}, logf: func(string, ...any) {}}
	p.touch()
	const idle, kill = 3 * time.Hour, 24 * time.Hour
	if why := p.exitAfter(idle, kill); why != "" {
		t.Fatalf("fresh proxy: %q", why)
	}
	// No request for 3 h: idle (not kill).
	lastAgo(p, 3*time.Hour+time.Second)
	if why := p.exitAfter(idle, kill); !strings.HasPrefix(why, "idle ") {
		t.Fatalf("3 h with no request: %q, want idle", why)
	}
	// A request in progress 23 h after its start: neither idle (0 while in progress) nor kill yet.
	p.active.Store(1)
	lastAgo(p, 23*time.Hour)
	if why := p.exitAfter(idle, kill); why != "" {
		t.Fatalf("a request 23 h in progress: %q, want stay", why)
	}
	// 24 h since its start: a hung request is killed too.
	lastAgo(p, 24*time.Hour+time.Second)
	if why := p.exitAfter(idle, kill); !strings.HasPrefix(why, "no request for ") {
		t.Fatalf("a request 24 h in progress: %q, want kill", why)
	}
	// A new request extends it.
	p.touch()
	if why := p.exitAfter(idle, kill); why != "" {
		t.Fatalf("after a new request: %q, want stay", why)
	}
	p.active.Store(0)
	// The last request 25 h ago, idle longer than kill: the kill limit still fires.
	lastAgo(p, 25*time.Hour)
	if why := p.exitAfter(48*time.Hour, kill); !strings.HasPrefix(why, "no request for ") {
		t.Fatalf("25 h with no request, idle 48 h: %q, want kill", why)
	}
}

// The kill timers are monotonic: p.last is an offset from the start of the process (time.Since), not UnixNano of the
// wall clock, so a jump of NTP neither kills a viewing nor delays the kill.
func TestKillMonotonic(t *testing.T) {
	p := &proxy{hosts: &hostMap{}, sizes: map[string]int64{}, logf: func(string, ...any) {}}
	p.touch()
	if d := time.Duration(p.last.Load()); d < 0 || d > time.Hour {
		t.Fatalf("last = %d (%s), want the monotonic time since the process start, not the Unix wall clock", p.last.Load(), d)
	}
	p.active.Store(1)
	lastAgo(p, 23*time.Hour)
	if why := p.exitAfter(3*time.Hour, 24*time.Hour); why != "" {
		t.Fatalf("a request 23 h in progress: %q, want stay", why)
	}
	lastAgo(p, 24*time.Hour+time.Second)
	if why := p.exitAfter(3*time.Hour, 24*time.Hour); !strings.HasPrefix(why, "no request for ") {
		t.Fatalf("a request 24 h in progress: %q, want kill", why)
	}
}

// The watchdog of main gets -kill from the flags (not the 24 h default or idle) and main writes <dir>/proxy.pid for
// proxy.php (mel_px_stop): a child of the test binary runs main with -idle 1s -kill 200ms.
func TestMainWatchdogKillFlag(t *testing.T) {
	if os.Getenv("MEL_PROXY_TEST_MAIN") == "1" {
		os.Args = []string{"mel_proxy", "-l", "127.0.0.1:0", "-dir", os.Getenv("MEL_PROXY_TEST_DIR"), "-idle", "1s", "-kill", "200ms"}
		main()
		return
	}
	dir := t.TempDir()
	ctx, cancel := context.WithTimeout(context.Background(), 3*time.Second)
	defer cancel()
	cmd := exec.CommandContext(ctx, os.Args[0], "-test.run=^TestMainWatchdogKillFlag$")
	cmd.Env = append(os.Environ(), "MEL_PROXY_TEST_MAIN=1", "MEL_PROXY_TEST_DIR="+dir)
	out, err := cmd.CombinedOutput()
	if err != nil {
		t.Fatalf("mel_proxy -idle 1s -kill 200ms: %v (timeout %v): %s", err, ctx.Err(), out)
	}
	if s := string(out); !strings.Contains(s, "no request for") || !strings.Contains(s, ": exit") {
		t.Fatalf("not exited by -kill: %s", s)
	}
	pidPath := filepath.Join(dir, "proxy.pid")
	b, err := os.ReadFile(pidPath)
	if err != nil || strings.TrimSpace(string(b)) != strconv.Itoa(cmd.Process.Pid) {
		t.Fatalf("proxy.pid: %q, %v; want pid %d", b, err, cmd.Process.Pid)
	}
	st, err := os.Stat(pidPath)
	if err != nil {
		t.Fatalf("proxy.pid stat: %v", err)
	}
	if st.Mode().Perm() != 0600 {
		t.Fatalf("proxy.pid mode %04o, want 0600", st.Mode().Perm())
	}
}
