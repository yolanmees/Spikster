package site

import (
	"fmt"
	"net"
	"os"
	"sort"
	"strings"
)

const (
	maintenanceStart  = "    # spikster-maintenance-start"
	maintenanceEnd    = "    # spikster-maintenance-end"
	maintenanceGuard  = "    if ($spikster_maintenance_bypass = 0) {"
	maintenanceReturn = "        return 503 \"Service temporarily unavailable. Please try again later.\";"
)

// ParseBypassIps turns the comma separated daemon parameter into a sorted,
// unique list of IP addresses. Anything that is not an IP is rejected so a
// bad value can never reach the nginx config.
func ParseBypassIps(raw string) ([]string, error) {
	seen := make(map[string]bool)
	ips := []string{}

	for _, item := range strings.Split(raw, ",") {
		ip := strings.TrimSpace(item)
		if ip == "" {
			continue
		}
		if net.ParseIP(ip) == nil {
			return nil, fmt.Errorf("invalid maintenance bypass IP %q", ip)
		}
		if !seen[ip] {
			seen[ip] = true
			ips = append(ips, ip)
		}
	}

	sort.Strings(ips)
	return ips, nil
}

// maintenanceBlock builds the marked nginx block. A direct client IP in the
// bypass list sets the flag to 1 and skips the 503 response. Proxy headers are
// not used, so a client cannot spoof its way past maintenance mode.
func maintenanceBlock(bypass []string) []string {
	block := []string{
		maintenanceStart,
		"    set $spikster_maintenance_bypass 0;",
	}

	for _, ip := range bypass {
		block = append(block,
			fmt.Sprintf("    if ($remote_addr = %q) {", ip),
			"        set $spikster_maintenance_bypass 1;",
			"    }",
		)
	}

	return append(block,
		maintenanceGuard,
		maintenanceReturn,
		"    }",
		maintenanceEnd,
	)
}

// applyMaintenanceMode adds or replaces the 503 rule in every server block
// that has a server_name. The markers make the edit repeatable and leave
// custom directives outside the marked block untouched.
func applyMaintenanceMode(config string, enabled bool, bypass []string) (string, bool) {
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

	block := maintenanceBlock(bypass)
	out := make([]string, 0, len(cleaned)+len(block))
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
				out = append(out, block...)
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
func SetMaintenanceMode(username string, enabled bool, bypass []string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyMaintenanceMode(string(data), enabled, bypass)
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
