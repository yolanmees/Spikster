package site

import (
	"fmt"
	"os"
	"regexp"
	"strconv"
	"strings"
)

const (
	requestTimeoutStart = "    # spikster-request-timeout-start"
	requestTimeoutEnd   = "    # spikster-request-timeout-end"
	defaultTimeoutLine  = "client_body_timeout 60s;"
	minRequestTimeout   = 10
	maxRequestTimeout   = 300
)

var requestTimeoutPattern = regexp.MustCompile(`^[0-9]{1,3}s?$`)

// RequestTimeoutLine is the timeout directive written into new vhosts.
func RequestTimeoutLine(timeout int) string {
	if timeout == 0 {
		return "    " + defaultTimeoutLine
	}
	return strings.Join(markedRequestTimeoutRule(timeout), "\n")
}

func normalizeRequestTimeout(value string) (int, error) {
	value = strings.TrimSpace(value)
	if value == "" {
		return 0, nil
	}
	if !requestTimeoutPattern.MatchString(value) {
		return 0, fmt.Errorf("invalid request timeout %q", value)
	}
	seconds, err := strconv.Atoi(strings.TrimSuffix(value, "s"))
	if err != nil || seconds < minRequestTimeout || seconds > maxRequestTimeout {
		return 0, fmt.Errorf("invalid request timeout %q", value)
	}
	return seconds, nil
}

func markedRequestTimeoutRule(seconds int) []string {
	value := strconv.Itoa(seconds) + "s"
	return []string{
		requestTimeoutStart,
		"    client_body_timeout " + value + ";",
		"    fastcgi_read_timeout " + value + ";",
		requestTimeoutEnd,
	}
}

// applyRequestTimeout replaces the old marked block with a new one, or removes
// it. Custom directive values stay untouched.
func applyRequestTimeout(config string, seconds int) (string, bool) {
	if seconds == 0 {
		cleaned := clearRequestTimeouts(config)
		return cleaned, cleaned != config
	}

	rule := markedRequestTimeoutRule(seconds)
	startMarker := strings.TrimSpace(requestTimeoutStart)
	endMarker := strings.TrimSpace(requestTimeoutEnd)
	lines := strings.Split(config, "\n")
	out := make([]string, 0, len(lines)+4)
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
	// vhost without a timeout line gets one after server_name.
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
				if t == defaultTimeoutLine {
					hasDefault = true
					break
				}
			}
			checked = true
		}
		if trimmed == defaultTimeoutLine {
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

// clearRequestTimeouts removes every marked block and restores the template
// default line in its place.
func clearRequestTimeouts(config string) string {
	lines := strings.Split(config, "\n")
	out := make([]string, 0, len(lines))
	for i := 0; i < len(lines); i++ {
		if strings.TrimSpace(lines[i]) == strings.TrimSpace(requestTimeoutStart) {
			for i+1 < len(lines) && strings.TrimSpace(lines[i+1]) != strings.TrimSpace(requestTimeoutEnd) {
				i++
			}
			i++
			out = append(out, "    "+defaultTimeoutLine)
			continue
		}
		out = append(out, lines[i])
	}
	return strings.Join(out, "\n")
}

// SetRequestTimeout validates the timeout, writes it to the site vhost and
// restores the old config if nginx rejects the result.
func SetRequestTimeout(username, timeout string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	seconds, err := normalizeRequestTimeout(timeout)
	if err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyRequestTimeout(string(data), seconds)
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
