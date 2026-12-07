package remote

import (
	"net"
	"strconv"
	"testing"
)

// TestJoinHostPortAcceptsIPv6 guards the fix for the go vet warning that
// the old "%s:%d" dial address did not work with IPv6 hosts.
func TestJoinHostPortAcceptsIPv6(t *testing.T) {
	addr := net.JoinHostPort("::1", strconv.Itoa(8123))
	if addr != "[::1]:8123" {
		t.Fatalf("address = %q, want [::1]:8123", addr)
	}

	host, port, err := net.SplitHostPort(addr)
	if err != nil || host != "::1" || port != "8123" {
		t.Fatalf("split(%q) = %q, %q, %v", addr, host, port, err)
	}
}
