package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	suspendStart = "    # spikster-suspend-start"
	suspendEnd   = "    # spikster-suspend-end"
	suspendRule  = "    return 503 \"This site is suspended. Please contact the site owner.\";"
)

// applySuspension adds or removes the suspended page in every server block
// that has a server_name. The rule goes above the maintenance rule so a
// suspended site keeps showing the suspended page when both are on.
func applySuspension(config string, suspended bool) (string, bool) {
	lines := strings.Split(config, "\n")

	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(suspendStart) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(suspendEnd) {
				skip = false
			}
			continue
		}
		cleaned = append(cleaned, line)
	}

	base := strings.Join(cleaned, "\n")
	if !suspended {
		return base, base != config
	}

	out := make([]string, 0, len(cleaned)+8)
	for i, line := range cleaned {
		out = append(out, line)
		if strings.TrimSpace(line) != "server {" {
			continue
		}

		// Only edit real site blocks, not other server blocks in the file.
		hasName := false
		depth := 1
		for j := i + 1; j < len(cleaned); j++ {
			trimmed := strings.TrimSpace(cleaned[j])
			if strings.HasPrefix(trimmed, "server_name ") && depth == 1 {
				hasName = true
				break
			}
			depth += strings.Count(cleaned[j], "{") - strings.Count(cleaned[j], "}")
			if depth <= 0 {
				break
			}
		}
		if hasName {
			out = append(out, suspendStart, suspendRule, suspendEnd)
		}
	}

	result := strings.Join(out, "\n")
	return result, result != config
}

// SetSuspended enables or disables the suspended page for a site. It validates
// the username, checks the result with nginx -t and restores the old config if
// that check fails.
func SetSuspended(username string, suspended bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applySuspension(string(data), suspended)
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
