package site

import (
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	uploadLimitStart = "    # spikster-upload-limit-start"
	uploadLimitEnd   = "    # spikster-upload-limit-end"
	uploadLimitRule  = "client_max_body_size"
	defaultLimitLine = "client_max_body_size 256M;"
)

var uploadLimitPattern = regexp.MustCompile(`^[1-9][0-9]{0,3}[KMG]$`)

// UploadLimitLine is the body size directive written into new vhosts.
func UploadLimitLine(limit string) string {
	if limit == "" {
		return "    " + defaultLimitLine
	}
	return markedLimitRule(limit)
}

func normalizeUploadLimit(limit string) (string, error) {
	limit = strings.TrimSpace(limit)
	if limit == "" {
		return "", nil
	}
	if !uploadLimitPattern.MatchString(limit) {
		return "", fmt.Errorf("invalid upload limit %q", limit)
	}
	return limit, nil
}

func markedLimitRule(limit string) string {
	return uploadLimitStart + "\n    " + uploadLimitRule + " " + limit + ";\n" + uploadLimitEnd
}

// applyUploadLimit replaces the old marked rule with a new one, or removes it.
// It first strips any marked block, then replaces the template default line or
// inserts a rule into generated vhosts. Custom directive values stay untouched.
func applyUploadLimit(config, limit string) (string, bool) {
	if limit == "" {
		cleaned := clearUploadLimits(config)
		return cleaned, cleaned != config
	}

	rule := strings.Split(markedLimitRule(limit), "\n")
	startMarker := strings.TrimSpace(uploadLimitStart)
	endMarker := strings.TrimSpace(uploadLimitEnd)
	lines := strings.Split(config, "\n")
	out := make([]string, 0, len(lines)+3)
	skip := false
	foundMarker := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if skip {
			if trimmed == endMarker {
				skip = false
			}
			continue
		}
		if trimmed == startMarker {
			out = append(out, rule...)
			skip = true
			foundMarker = true
			continue
		}
		out = append(out, line)
	}
	if foundMarker {
		updated := strings.Join(out, "\n")
		return updated, updated != config
	}

	// No marked block: replace the template default line in place. A generated
	// vhost without a limit line gets one after server_name; custom vhosts with
	// their own directives stay untouched.
	out = out[:0]
	checked := false
	hasDefault := false
	for i, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == "server {" {
			checked = false
			hasDefault = false
		}
		if !checked && strings.HasPrefix(trimmed, "server_name ") {
			for j := i + 1; j < len(lines); j++ {
				t := strings.TrimSpace(lines[j])
				if t == "}" {
					break
				}
				if t == defaultLimitLine {
					hasDefault = true
					break
				}
			}
			checked = true
		}
		if trimmed == defaultLimitLine {
			out = append(out, rule...)
			continue
		}
		out = append(out, line)
		if strings.HasPrefix(trimmed, "server_name ") && !hasDefault {
			template := false
			for j := i + 1; j < len(lines); j++ {
				t := strings.TrimSpace(lines[j])
				if t == "}" {
					break
				}
				if strings.HasPrefix(t, "root ") && !strings.Contains(t, "autoindex") {
					template = true
					break
				}
			}
			if template {
				out = append(out, rule...)
			}
		}
	}

	updated := strings.Join(out, "\n")
	return updated, updated != config
}

// clearUploadLimits removes every marked block and restores the template
// default line in its place.
func clearUploadLimits(config string) string {
	lines := strings.Split(config, "\n")
	out := make([]string, 0, len(lines))
	for i := 0; i < len(lines); i++ {
		if strings.TrimSpace(lines[i]) == strings.TrimSpace(uploadLimitStart) {
			for i+1 < len(lines) && strings.TrimSpace(lines[i+1]) != strings.TrimSpace(uploadLimitEnd) {
				i++
			}
			i++
			out = append(out, "    "+defaultLimitLine)
			continue
		}
		out = append(out, lines[i])
	}
	return strings.Join(out, "\n")
}

// SetNginxUploadLimit validates the limit, writes it to the site vhost and
// restores the old config if nginx rejects the result.
func SetNginxUploadLimit(username, limit string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	normalized, err := normalizeUploadLimit(limit)
	if err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyUploadLimit(string(data), normalized)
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
