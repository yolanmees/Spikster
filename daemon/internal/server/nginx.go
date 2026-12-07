package server

import (
	"fmt"
	"os/exec"
	"strings"
)

// nginxTestCommand keeps the config check fixed. No panel input reaches the command.
var nginxTestCommand = func() ([]byte, error) {
	return exec.Command("nginx", "-t").CombinedOutput()
}

// TestNginxConfig runs nginx -t and returns its output. A broken config is
// reported with the nginx output so the panel can show the exact error.
func TestNginxConfig() (string, error) {
	out, err := nginxTestCommand()
	text := strings.TrimSpace(string(out))
	if err != nil {
		if text == "" {
			return "", fmt.Errorf("nginx config test failed")
		}

		return text, fmt.Errorf("nginx config test failed: %s", text)
	}

	return text, nil
}
