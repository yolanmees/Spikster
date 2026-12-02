package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	maintenanceStart = "    # spikster-maintenance-start"
	maintenanceEnd   = "    # spikster-maintenance-end"
	maintenanceRule  = "    return 503 \"Service temporarily unavailable. Please try again later.\";"
)

// applyMaintenanceMode adds or removes the 503 rule in every server block that
// has a server_name. The markers make the edit repeatable and leave custom
// directives outside the marked block untouched.
func applyMaintenanceMode(config string, enabled bool) (string, bool) {
	lines := strings.Split(config, "\n")

	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(maintenanceStart) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(maintenanceEnd) {
				skip = false
			}
			continue
		}
		cleaned = append(cleaned, line)
	}

	base := strings.Join(cleaned, "\n")
	if !enabled {
		return base, base != config
	}

	out := make([]string, 0, len(cleaned)+8)
	inServer := false
	depth := 0
	inserted := false
	for _, line := range cleaned {
		trimmed := strings.TrimSpace(line)
		if !inServer && trimmed == "server {" {
			inServer = true
			depth = 1
			inserted = false
			out = append(out, line)
			continue
		}

		out = append(out, line)
		if inServer {
			if !inserted && strings.HasPrefix(trimmed, "server_name ") {
				out = append(out, maintenanceStart, maintenanceRule, maintenanceEnd)
				inserted = true
			}
			depth += strings.Count(line, "{") - strings.Count(line, "}")
			if depth <= 0 {
				inServer = false
			}
		}
	}

	result := strings.Join(out, "\n")
	return result, result != config
}

// SetMaintenanceMode enables or disables the 503 page for a site. It validates
// the username, checks the result with nginx -t and restores the old config if
// that check fails.
func SetMaintenanceMode(username string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyMaintenanceMode(string(data), enabled)
	if !changed {
		return nil
	}
	if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
		return err
	}
	if err := run("nginx", "-t"); err != nil {
		os.WriteFile(path, data, 0644)
		return fmt.Errorf("nginx config test failed: %w", err)
	}
	return reloadService("nginx")
}
