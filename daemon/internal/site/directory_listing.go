package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	listingStart = "    # spikster-directory-listing-start"
	listingEnd   = "    # spikster-directory-listing-end"
	listingRule  = "    autoindex on;"
)

// applyDirectoryListing adds or removes the autoindex rule in every server
// block that has a server_name. Both the HTTP and the TLS vhost need the rule
// because visitors can reach either one. Marked blocks are replaced on every
// update so custom directives outside them stay untouched.
func applyDirectoryListing(config string, enabled bool) (string, bool) {
	lines := strings.Split(config, "\n")

	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(listingStart) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(listingEnd) {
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

	out := make([]string, 0, len(cleaned)+3)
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
				out = append(out, listingStart, listingRule, listingEnd)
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

// SetDirectoryListing enables or disables directory listings for a site. It
// validates the username, checks the result with nginx -t and restores the old
// config if that check fails.
func SetDirectoryListing(username string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyDirectoryListing(string(data), enabled)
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
