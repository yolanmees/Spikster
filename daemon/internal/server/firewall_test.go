package server

import (
	"fmt"
	"strings"
	"testing"
)

func TestFirewallAllowRdpUsesOnlyTheFixedPort(t *testing.T) {
	var calls [][]string
	run := func(args ...string) ([]byte, error) {
		calls = append(calls, args)
		return []byte("Rule added"), nil
	}

	if err := firewallAllow(run); err != nil {
		t.Fatalf("firewallAllow() = %v, want nil", err)
	}
	if len(calls) != 1 {
		t.Fatalf("ufw calls = %d, want 1", len(calls))
	}
	joined := strings.Join(calls[0], " ")
	if !strings.Contains(joined, RdpPort) || !strings.Contains(joined, "tcp") {
		t.Errorf("ufw call = %q, want the fixed RDP TCP port", joined)
	}
	if strings.ContainsAny(joined, ";|&$`'") {
		t.Errorf("ufw call = %q, want no shell syntax", joined)
	}
}

func TestFirewallAllowRdpReportsUFWFailure(t *testing.T) {
	run := func(args ...string) ([]byte, error) {
		return []byte("ufw not enabled"), fmt.Errorf("exit status 1")
	}

	if err := firewallAllow(run); err == nil || !strings.Contains(err.Error(), "ufw not enabled") {
		t.Errorf("firewallAllow() = %v, want ufw error", err)
	}
}
