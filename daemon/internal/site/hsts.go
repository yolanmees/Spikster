package site

import (
	"fmt"
	"os"
)

const (
	hstsStart = "    # spikster-hsts-start"
	hstsEnd   = "    # spikster-hsts-end"
	hstsRule  = `    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;`
)

// applyHsts adds the HSTS header to TLS server blocks only. Sending the header
// over plain HTTP has no effect in browsers, so the port 80 block is left
// alone. Certbot may add or rewrite TLS blocks later, and marked blocks are
// replaced on the next update.
func applyHsts(config string, enabled bool) (string, bool) {
	base := stripMarkedBlock(config, hstsStart, hstsEnd)
	if !enabled {
		return base, base != config
	}
	result := insertInTlsBlocks(base, hstsStart, hstsRule, hstsEnd)
	return result, result != config
}

// SetHsts enables or disables HSTS for a site. It validates the username
// before touching the filesystem and restores the old config if nginx rejects
// the change.
func SetHsts(username string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyHsts(string(data), enabled)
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
