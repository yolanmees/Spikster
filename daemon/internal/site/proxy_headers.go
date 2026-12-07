package site

import (
	"fmt"
	"os"
	"strings"
)

const (
	proxyHeadersStart = "    # spikster-proxy-headers-start"
	proxyHeadersEnd   = "    # spikster-proxy-headers-end"
)

// proxyHeadersRule is written inside every server block with a server_name.
// The values are nginx built in variables only. They carry the original
// request data from the reverse proxy to PHP and to upstream applications.
const proxyHeadersRule = `    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Forwarded-Host $host;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";`

// applyProxyHeaders adds or removes the marked proxy header block in every
// server block with a server_name, so HTTP and TLS vhosts are both covered.
// Rules outside the markers stay untouched and repeated calls stay stable.
func applyProxyHeaders(config string, enabled bool) (string, bool) {
	base := stripMarkedBlock(config, proxyHeadersStart, proxyHeadersEnd)
	if !enabled {
		return base, base != config
	}

	block := []string{proxyHeadersStart, proxyHeadersRule, proxyHeadersEnd}
	lines := strings.Split(base, "\n")
	out := make([]string, 0, len(lines)+len(block))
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

// SetProxyHeaders enables or disables the proxy headers for a site. It
// validates the username before touching the filesystem and restores the old
// config if nginx rejects the result.
func SetProxyHeaders(username string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyProxyHeaders(string(data), enabled)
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
