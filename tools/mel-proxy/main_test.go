// SPDX-License-Identifier: MIT
// Copyright (c) 2026 Aidar Garikhanov

package main

import (
	"strings"
	"testing"
	"time"
)

// The kill runs from the last request, not the start: requests extend it; a hung one does not.
func TestKillFromLastRequest(t *testing.T) {
	p := &proxy{hosts: &hostMap{}, sizes: map[string]int64{}, logf: func(string, ...any) {}}
	p.touch()
	const idle, kill = 3 * time.Hour, 24 * time.Hour
	if why := p.exitAfter(idle, kill); why != "" {
		t.Fatalf("fresh proxy: %q", why)
	}
	// No request for 3 h: idle (not kill).
	p.last.Store(time.Now().Add(-3*time.Hour - time.Second).UnixNano())
	if why := p.exitAfter(idle, kill); !strings.HasPrefix(why, "idle ") {
		t.Fatalf("3 h with no request: %q, want idle", why)
	}
	// A request in progress 23 h after its start: neither idle (0 while in progress) nor kill yet.
	p.active.Store(1)
	p.last.Store(time.Now().Add(-23 * time.Hour).UnixNano())
	if why := p.exitAfter(idle, kill); why != "" {
		t.Fatalf("a request 23 h in progress: %q, want stay", why)
	}
	// 24 h since its start: a hung request is killed too.
	p.last.Store(time.Now().Add(-24*time.Hour - time.Second).UnixNano())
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
	p.last.Store(time.Now().Add(-25 * time.Hour).UnixNano())
	if why := p.exitAfter(48*time.Hour, kill); !strings.HasPrefix(why, "no request for ") {
		t.Fatalf("25 h with no request, idle 48 h: %q, want kill", why)
	}
}
