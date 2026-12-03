package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	canonicalStart = "    # spikster-canonical-host-start"
	canonicalEnd   = "    # spikster-canonical-host-end"
)

// canonicalAlternate returns the www form that should redirect to the chosen
// host. Aliases and other domains on the same vhost are left alone.
func canonicalAlternate(host string) string {
	if strings.HasPrefix(host, "www.") {
		return strings.TrimPrefix(host, "www.")
	}
	return "www." + host
}

func canonicalBlock(host string) []string {
	return []string{
		canonicalStart,
		fmt.Sprintf("    if ($host = %s) { return 301 $scheme://%s$request_uri; }", canonicalAlternate(host), host),
		canonicalEnd,
	}
}

// applyCanonicalHost replaces the marked canonical host block. An empty host
// removes the rule. The block is inserted after server_name in every server
// block so both HTTP and TLS requests use the same preference.
func applyCanonicalHost(config string, host string) (string, bool) {
	lines := strings.Split(config, "\n")

	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(canonicalStart) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(canonicalEnd) {
				skip = false
			}
			continue
		}
		cleaned = append(cleaned, line)
	}

	base := strings.Join(cleaned, "\n")
	if host == "" {
		return base, base != config
	}

	out := make([]string, 0, len(cleaned)+3)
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
			out = append(out, canonicalBlock(host)...)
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

// SetCanonicalHost writes the preferred host into the site vhost and checks
// nginx before reloading. A failed test restores the previous config.
func SetCanonicalHost(username string, host string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if host != "" {
		if err := validateDomain(host); err != nil {
			return err
		}
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyCanonicalHost(string(data), host)
	if changed {
		if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
			return err
		}
	}
	// Always test, even when the marked block is unchanged. A broken vhost
	// must be reported instead of being accepted as a successful update.
	if err := run("nginx", "-t"); err != nil {
		if changed {
			os.WriteFile(path, data, 0644)
		}
		return fmt.Errorf("nginx config test failed: %w", err)
	}
	return reloadService("nginx")
}
