package site

import (
	"encoding/json"
	"fmt"
	"net/netip"
	"os"
	"strings"
)

const (
	wafStart      = "    # spikster-waf-filter-start"
	wafEnd        = "    # spikster-waf-filter-end"
	wafMaxEntries = 50
)

// ParseWafIps reads a JSON list of IP addresses or networks and returns only
// clean nginx deny values. Panel text never reaches the vhost directly.
func ParseWafIps(raw string) ([]string, error) {
	var entries []string
	if err := json.Unmarshal([]byte(raw), &entries); err != nil {
		return nil, fmt.Errorf("invalid ip list: %w", err)
	}
	if len(entries) > wafMaxEntries {
		return nil, fmt.Errorf("too many ip entries: %d", len(entries))
	}

	seen := make(map[string]bool, len(entries))
	out := make([]string, 0, len(entries))
	for _, entry := range entries {
		value := strings.TrimSpace(entry)
		if value == "" {
			continue
		}

		var prefix netip.Prefix
		if strings.Contains(value, "/") {
			parsed, err := netip.ParsePrefix(value)
			if err != nil {
				return nil, fmt.Errorf("invalid network %q", value)
			}
			prefix = parsed.Masked()
		} else {
			addr, err := netip.ParseAddr(value)
			if err != nil {
				return nil, fmt.Errorf("invalid ip %q", value)
			}
			if !seen[addr.String()] {
				seen[addr.String()] = true
				out = append(out, addr.String())
			}
			continue
		}

		if !seen[prefix.String()] {
			seen[prefix.String()] = true
			out = append(out, prefix.String())
		}
	}

	return out, nil
}

func wafBlock(ips []string) []string {
	block := []string{wafStart}
	for _, ip := range ips {
		block = append(block, "    deny "+ip+";")
	}
	return append(block, wafEnd)
}

// applyWafFilter replaces the marked deny list in every server block. An
// empty list removes the rule. Other directives stay as they are.
func applyWafFilter(config string, ips []string) (string, bool) {
	lines := strings.Split(config, "\n")

	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(wafStart) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(wafEnd) {
				skip = false
			}
			continue
		}
		cleaned = append(cleaned, line)
	}

	base := strings.Join(cleaned, "\n")
	if len(ips) == 0 {
		return base, base != config
	}

	out := make([]string, 0, len(cleaned)+len(ips)+2)
	inServer := false
	inserted := false
	depth := 0
	for _, line := range cleaned {
		trimmed := strings.TrimSpace(line)
		if !inServer && trimmed == "server {" {
			inServer = true
			inserted = false
			depth = 1
			out = append(out, line)
			continue
		}

		out = append(out, line)
		if !inServer {
			continue
		}
		if !inserted && strings.HasPrefix(trimmed, "server_name ") {
			out = append(out, wafBlock(ips)...)
			inserted = true
		}
		depth += strings.Count(line, "{") - strings.Count(line, "}")
		if depth <= 0 {
			inServer = false
		}
	}

	result := strings.Join(out, "\n")
	return result, result != config
}

// SetWafFilter writes the deny list into the site vhost. A failed nginx test
// restores the previous config before the error is returned.
func SetWafFilter(username string, raw string) error {
	if err := validateUsername(username); err != nil {
		return err
	}

	ips, err := ParseWafIps(raw)
	if err != nil {
		return err
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyWafFilter(string(data), ips)
	if changed {
		if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
			return err
		}
	}
	if err := run("nginx", "-t"); err != nil {
		if changed {
			os.WriteFile(path, data, 0644)
		}
		return fmt.Errorf("nginx config test failed: %w", err)
	}
	return reloadService("nginx")
}
