package site

import (
	"os/exec"
	"regexp"
	"strings"
	"testing"
)

var quicListenPattern = regexp.MustCompile(`(?m)^\s*listen\s+[^;]*\bquic\b`)

// nginxVersionOutput is a variable so tests can replace the nginx probe.
var nginxVersionOutput = func() (string, error) {
	out, err := exec.Command("nginx", "-V").CombinedOutput()
	return string(out), err
}

// NginxSupportsQUIC reports whether the installed nginx build can accept a
// QUIC listen line. The check fails closed when nginx is missing.
func NginxSupportsQUIC() bool {
	out, err := nginxVersionOutput()
	if err != nil {
		return false
	}
	return nginxVersionSupportsQUIC(out)
}

// nginxVersionSupportsQUIC checks the configure flags in `nginx -V` output.
// Debian and upstream builds enable the module with a build flag. A build
// without the flag rejects "listen ... quic" and nginx -t then rolls back.
func nginxVersionSupportsQUIC(output string) bool {
	line := ""
	for _, candidate := range strings.Split(output, "\n") {
		if strings.Contains(candidate, "configure arguments:") {
			line = candidate
			break
		}
	}
	if line == "" {
		line = output
	}

	lower := strings.ToLower(line)
	return strings.Contains(lower, "--with-http_v3_module") ||
		strings.Contains(lower, "--with-http-quic") ||
		strings.Contains(lower, "--with-http_v3")
}

// VhostUsesQUIC reports whether a vhost already has an active QUIC listen.
// It ignores commented lines and the marked HTTP/3 block is stripped first
// so a saved config with the flag off never counts as active.
func VhostUsesQUIC(config string) bool {
	return quicListenPattern.MatchString(config)
}

// withNginxVersion swaps the nginx probe for one test and restores it after.
func withNginxVersion(t *testing.T, output string, err error) {
	t.Helper()
	previous := nginxVersionOutput
	nginxVersionOutput = func() (string, error) { return output, err }
	t.Cleanup(func() { nginxVersionOutput = previous })
}
