package site

import (
	"fmt"
	"os"
)

const (
	minTlsStart = "    # spikster-min-tls-start"
	minTlsEnd   = "    # spikster-min-tls-end"
)

func minTlsRule(version string) string {
	if version == "1.3" {
		return "    ssl_protocols TLSv1.3;"
	}
	return "    ssl_protocols TLSv1.2 TLSv1.3;"
}

// applyMinTlsVersion sets the protocol rule on TLS server blocks only. An
// empty version resets the site to the nginx default and removes our rule.
func applyMinTlsVersion(config, version string) (string, bool) {
	base := stripMarkedBlock(config, minTlsStart, minTlsEnd)
	if version == "" {
		return base, base != config
	}
	result := insertInTlsBlocks(base, minTlsStart, minTlsRule(version), minTlsEnd)
	return result, result != config
}

// SetMinTlsVersion validates input before touching the filesystem and
// restores the old config if nginx rejects the change.
func SetMinTlsVersion(username, version string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if version != "" && version != "1.2" && version != "1.3" {
		return fmt.Errorf("invalid TLS version %q", version)
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyMinTlsVersion(string(data), version)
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
