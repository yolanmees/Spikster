package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	compressionStart = "    # spikster-compression-start"
	compressionEnd   = "    # spikster-compression-end"
)

var compressionModes = map[string]bool{
	"off":         true,
	"gzip":        true,
	"gzip+brotli": true,
}

// ParseCompressionMode accepts only modes the daemon can write safely.
func ParseCompressionMode(raw string) (string, error) {
	if !compressionModes[raw] {
		return "", fmt.Errorf("invalid compression mode %q", raw)
	}
	return raw, nil
}

// compressionBlock builds fixed nginx lines for one server block. No panel
// text is written into the config, so nothing can inject nginx syntax.
func compressionBlock(mode string, browserCache bool) []string {
	block := []string{compressionStart}
	if mode == "gzip" || mode == "gzip+brotli" {
		block = append(block,
			"    gzip on;",
			"    gzip_min_length 1024;",
			"    gzip_types text/plain text/css application/json application/javascript application/xml image/svg+xml;",
		)
		if mode == "gzip+brotli" {
			block = append(block,
				"    brotli on;",
				"    brotli_types text/plain text/css application/json application/javascript application/xml image/svg+xml;",
			)
		}
	}
	if browserCache {
		block = append(block,
			`    location ~* \.(?:css|js|jpg|jpeg|png|gif|webp|avif|svg|ico|woff|woff2|ttf|eot|map)$ {`,
			"        expires 30d;",
			`        add_header Cache-Control "public, immutable";`,
			"    }",
		)
	}
	return append(block, compressionEnd)
}

// applyCompression replaces the marked block in every server block with a
// server name, so both the HTTP and TLS vhost get the same settings.
func applyCompression(config, mode string, browserCache bool) (string, bool) {
	base := stripMarkedBlock(config, compressionStart, compressionEnd)
	if mode == "off" && !browserCache {
		return base, base != config
	}
	rule := compressionBlock(mode, browserCache)
	lines := strings.Split(base, "\n")
	out := make([]string, 0, len(lines)+len(rule))
	inServer := false
	depth := 0
	inserted := false
	for _, line := range lines {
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
				out = append(out, rule...)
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

// SetCompression validates the input, writes the block and restores the old
// config when nginx rejects the result.
func SetCompression(username, mode string, browserCache bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if _, err := ParseCompressionMode(mode); err != nil {
		return err
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyCompression(string(data), mode, browserCache)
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
