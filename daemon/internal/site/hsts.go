package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	hstsStart = "    # spikster-hsts-start"
	hstsEnd   = "    # spikster-hsts-end"
	hstsRule  = `    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;`
)

// stripHstsMarkers removes a previously written marked block so updates stay
// repeatable and a disabled site keeps clean nginx config.
func stripHstsMarkers(config string) string {
	lines := strings.Split(config, "\n")
	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(hstsStart) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(hstsEnd) {
				skip = false
			}
			continue
		}
		cleaned = append(cleaned, line)
	}
	return strings.Join(cleaned, "\n")
}

// applyHsts adds the HSTS header to TLS server blocks only. Sending the header
// over plain HTTP has no effect in browsers, so the port 80 block is left
// alone. Certbot may add or rewrite TLS blocks later, and marked blocks are
// replaced on the next update.
func applyHsts(config string, enabled bool) (string, bool) {
	base := stripHstsMarkers(config)
	if !enabled {
		return base, base != config
	}

	lines := strings.Split(base, "\n")
	out := make([]string, 0, len(lines)+3)
	for i := 0; i < len(lines); {
		line := lines[i]
		if strings.TrimSpace(line) != "server {" {
			out = append(out, line)
			i++
			continue
		}

		depth := 0
		tls := false
		serverName := -1
		end := i
		for ; end < len(lines); end++ {
			trimmed := strings.TrimSpace(lines[end])
			lower := strings.ToLower(trimmed)
			if depth == 1 {
				if strings.HasPrefix(lower, "listen ") && strings.Contains(lower, "443") && strings.Contains(lower, "ssl") {
					tls = true
				}
				if serverName < 0 && strings.HasPrefix(trimmed, "server_name ") {
					serverName = end
				}
			}
			depth += strings.Count(lines[end], "{") - strings.Count(lines[end], "}")
			if depth <= 0 {
				break
			}
		}

		if !tls || serverName < 0 {
			out = append(out, lines[i:end+1]...)
			i = end + 1
			continue
		}

		out = append(out, lines[i:serverName+1]...)
		out = append(out, hstsStart, hstsRule, hstsEnd)
		out = append(out, lines[serverName+1:end+1]...)
		i = end + 1
	}

	result := strings.Join(out, "\n")
	return result, result != config
}

// SetHsts enables or disables HSTS for a site. It validates the username
// before touching the filesystem and restores the old config if nginx rejects
// the change.
func SetHsts(username string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyHsts(string(data), enabled)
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
