package socketpath

import "testing"

func TestPath(t *testing.T) {
	t.Setenv("SPIKSTER_SOCKET_PATH", "")
	if got := Path(); got != Default {
		t.Errorf("Path() = %q, want %q", got, Default)
	}

	t.Setenv("SPIKSTER_SOCKET_PATH", "/tmp/spikster-test.sock")
	if got := Path(); got != "/tmp/spikster-test.sock" {
		t.Errorf("Path() = %q, want test path", got)
	}

	t.Setenv("SPIKSTER_SOCKET_PATH", "   ")
	if got := Path(); got != Default {
		t.Errorf("Path() with blank env = %q, want %q", got, Default)
	}
}
