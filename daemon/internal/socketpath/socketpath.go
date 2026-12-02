// Package socketpath resolves the daemon unix socket path.
package socketpath

import (
	"os"
	"strings"
)

// Default is the socket path used on a normal install.
const Default = "/var/run/spikster.sock"

// Path returns the configured socket path. SPIKSTER_SOCKET_PATH is meant for
// isolated test instances, it never changes the default for a real install.
func Path() string {
	if p := strings.TrimSpace(os.Getenv("SPIKSTER_SOCKET_PATH")); p != "" {
		return p
	}
	return Default
}
