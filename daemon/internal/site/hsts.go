package site

import (
	"fmt"
	"os"
)

const (
	hstsStart = "    # spikster-hsts-start"
	hstsEnd   = "    # spikster-hsts-end"
	hstsRule  = `    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;`

	// DefaultHstsMaxAge is one year, used when a site has no saved value.
	DefaultHstsMaxAge = 31536000
	// MaxHstsMaxAge is the largest value the panel accepts.
	MaxHstsMaxAge = 31536000
)

func hstsRuleFor(maxAge int) string {
	return fmt.Sprintf(`    add_header Strict-Transport-Security "max-age=%d; includeSubDomains" always;`, maxAge)
}

// applyHsts adds the HSTS header to TLS server blocks only. Sending the header
// over plain HTTP has no effect in browsers, so the port 80 block is left
// alone. Certbot may add or rewrite TLS blocks later, and marked blocks are
// replaced on the next update.
func applyHsts(config string, enabled bool) (string, bool) {
	return applyHstsWithMaxAge(config, enabled, DefaultHstsMaxAge)
}

func applyHstsWithMaxAge(config string, enabled bool, maxAge int) (string, bool) {
	base := stripMarkedBlock(config, hstsStart, hstsEnd)
	if !enabled {
		return base, base != config
	}
	result := insertInTlsBlocks(base, hstsStart, hstsRuleFor(maxAge), hstsEnd)
	return result, result != config
}

// SetHsts enables or disables HSTS for a site. It validates the username
// before touching the filesystem and restores the old config if nginx rejects
// the change.
func SetHsts(username string, enabled bool, maxAge int) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if maxAge < 0 || maxAge > MaxHstsMaxAge {
		return fmt.Errorf("invalid HSTS max age")
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyHstsWithMaxAge(string(data), enabled, maxAge)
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
