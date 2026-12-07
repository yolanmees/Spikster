package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	http3Start = "    # spikster-http3-start"
	http3End   = "    # spikster-http3-end"
)

// applyHttp3 adds the QUIC listen lines and the Alt-Svc header to TLS server
// blocks only. Marked lines are stripped first so certbot rewrites and repeat
// updates cannot stack rules. The IPv6 listen line is only added when the
// vhost already listens on IPv6 over TLS.
func applyHttp3(config string, enabled bool) (string, bool) {
	base := stripMarkedBlock(config, http3Start, http3End)
	if !enabled {
		return base, base != config
	}

	lines := strings.Split(base, "\n")
	blocks := tlsServerBlocks(base)
	for i := len(blocks) - 1; i >= 0; i-- {
		b := blocks[i]
		if b.serverName < 0 {
			continue
		}

		ipv6 := false
		for j := b.start + 1; j < b.end && j < len(lines); j++ {
			lower := strings.ToLower(strings.TrimSpace(lines[j]))
			if strings.HasPrefix(lower, "listen ") && strings.Contains(lower, "[::]:443") && strings.Contains(lower, "ssl") {
				ipv6 = true
			}
		}

		rule := []string{
			http3Start,
			"    listen 443 quic;",
		}
		if ipv6 {
			rule = append(rule, "    listen [::]:443 quic;")
		}
		rule = append(rule,
			"    http3 on;",
			`    add_header Alt-Svc 'h3=":443"; ma=86400' always;`,
			http3End,
		)

		updated := make([]string, 0, len(lines)+len(rule))
		updated = append(updated, lines[:b.serverName+1]...)
		updated = append(updated, rule...)
		updated = append(updated, lines[b.serverName+1:]...)
		lines = updated
	}

	result := strings.Join(lines, "\n")
	return result, result != config
}

// SetHttp3 enables or disables HTTP/3 for a site. It validates the username
// before touching the filesystem and restores the old config if nginx rejects
// the change. Sites on nginx builds without QUIC support keep their old config.
func SetHttp3(username string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyHttp3(string(data), enabled)
	if !changed {
		return nil
	}
	if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
		return err
	}
	if enabled && !NginxSupportsQUIC() {
		os.WriteFile(path, data, 0644)
		return fmt.Errorf("nginx has no QUIC support")
	}
	if err := run("nginx", "-t"); err != nil {
		os.WriteFile(path, data, 0644)
		return fmt.Errorf("nginx config test failed: %w", err)
	}
	return reloadService("nginx")
}
