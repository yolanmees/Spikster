package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	redirectStart = "    # spikster-https-redirect-start"
	redirectEnd   = "    # spikster-https-redirect-end"
	redirectRule  = "    return 301 https://$host$request_uri;"
)

// applyHttpsRedirect adds or removes the HTTP to HTTPS redirect in the first
// server block of an nginx config. The markers make the change repeatable and
// keep the rule out of any TLS server block added later by certbot.
func applyHttpsRedirect(config string, enabled bool) (string, bool) {
	lines := strings.Split(config, "\n")

	// Remove any existing marked block first.
	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		if strings.TrimSpace(line) == strings.TrimSpace(redirectStart) {
			skip = true
			continue
		}
		if skip {
			if strings.TrimSpace(line) == strings.TrimSpace(redirectEnd) {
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

	// Insert after server_name in the first server block. Our vhost template
	// always puts the port 80 block first.
	for i, line := range cleaned {
		if strings.TrimSpace(line) == "server {" {
			for j := i + 1; j < len(cleaned); j++ {
				if strings.HasPrefix(strings.TrimSpace(cleaned[j]), "server_name ") {
					block := []string{redirectStart, redirectRule, redirectEnd}
					out := make([]string, 0, len(cleaned)+len(block))
					out = append(out, cleaned[:j+1]...)
					out = append(out, block...)
					out = append(out, cleaned[j+1:]...)
					result := strings.Join(out, "\n")
					return result, result != config
				}
				if strings.TrimSpace(cleaned[j]) == "}" {
					break
				}
			}
			break
		}
	}

	return base, base != config
}

// SetHttpsRedirect enables or disables the HTTP to HTTPS redirect for a site.
// It validates the username before touching the filesystem, checks the result
// with nginx -t and restores the old config if that check fails.
func SetHttpsRedirect(username string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyHttpsRedirect(string(data), enabled)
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
