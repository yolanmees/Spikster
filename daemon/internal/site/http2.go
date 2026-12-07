package site

import (
	"fmt"
	"os"
	"regexp"
	"strings"
)

var http2Flag = regexp.MustCompile(`(?i)\s+http2\b`)

// applyHttp2 adds or removes the http2 flag on TLS listen lines only.
// Certbot writes "listen 443 ssl;" for new certificates and the install
// flow enables HTTP/2 by appending the flag. Both forms are handled here.
func applyHttp2(config string, enabled bool) (string, bool) {
	lines := strings.Split(config, "\n")
	blocks := tlsServerBlocks(config)
	inTls := make([]bool, len(lines))
	for _, b := range blocks {
		for i := b.start; i <= b.end && i < len(lines); i++ {
			inTls[i] = true
		}
	}

	for i, line := range lines {
		if !inTls[i] {
			continue
		}
		lower := strings.ToLower(strings.TrimSpace(line))
		if !strings.HasPrefix(lower, "listen ") || !strings.Contains(lower, "443") || !strings.Contains(lower, "ssl") {
			continue
		}
		semi := strings.Index(line, ";")
		if semi < 0 {
			continue
		}
		directive := line[:semi]
		rest := line[semi:]
		if enabled {
			if http2Flag.MatchString(directive) {
				continue
			}
			lines[i] = directive + " http2" + rest
			continue
		}
		if !http2Flag.MatchString(directive) {
			continue
		}
		lines[i] = http2Flag.ReplaceAllString(directive, "") + rest
	}

	result := strings.Join(lines, "\n")
	return result, result != config
}

// SetHttp2 enables or disables HTTP/2 for a site. It validates the username
// before touching the filesystem and restores the old config if nginx rejects
// the change.
func SetHttp2(username string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyHttp2(string(data), enabled)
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
