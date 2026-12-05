package site

import (
	"fmt"
	"net"
	"net/url"
	"os"
	"strconv"
	"strings"
)

const (
	reverseProxyStart = "    # spikster-reverse-proxy-start"
	reverseProxyEnd   = "    # spikster-reverse-proxy-end"
)

// ParseProxyTarget accepts only a local http or https host and port. The
// returned value is used verbatim in proxy_pass, so no panel text can add
// nginx syntax or point the site at an external server. An empty target means
// the rule must be removed.
func ParseProxyTarget(raw string) (string, error) {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return "", nil
	}

	u, err := url.Parse(raw)
	if err != nil {
		return "", fmt.Errorf("invalid proxy target %q", raw)
	}
	if u.Scheme != "http" && u.Scheme != "https" {
		return "", fmt.Errorf("invalid proxy target scheme %q", u.Scheme)
	}
	if u.User != nil || u.RawQuery != "" || u.Fragment != "" {
		return "", fmt.Errorf("invalid proxy target %q", raw)
	}
	if path := u.EscapedPath(); path != "" && path != "/" {
		return "", fmt.Errorf("invalid proxy target path %q", path)
	}

	host := strings.ToLower(u.Hostname())
	if !isLocalProxyHost(host) {
		return "", fmt.Errorf("invalid proxy target host %q", host)
	}

	port := u.Port()
	if port == "" {
		if u.Scheme == "https" {
			port = "443"
		} else {
			port = "80"
		}
	}
	number, err := strconv.Atoi(port)
	if err != nil || number < 1 || number > 65535 {
		return "", fmt.Errorf("invalid proxy target port %q", port)
	}

	return u.Scheme + "://" + net.JoinHostPort(host, port), nil
}

// isLocalProxyHost allows loopback addresses only. A panel must not be able
// to make a site silently forward traffic to another server.
func isLocalProxyHost(host string) bool {
	if host == "localhost" || host == "::1" {
		return true
	}
	ip := net.ParseIP(host)
	return ip != nil && ip.IsLoopback()
}

// reverseProxyBlock builds fixed nginx lines. The target is the only panel
// value and it is parsed above into a strict scheme, host and port string.
func reverseProxyBlock(target string) []string {
	return []string{
		reverseProxyStart,
		"    location / {",
		"        proxy_pass " + target + ";",
		"        proxy_http_version 1.1;",
		"        proxy_set_header Host $host;",
		"        proxy_set_header X-Real-IP $remote_addr;",
		"        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;",
		"        proxy_set_header X-Forwarded-Proto $scheme;",
		"        proxy_set_header Upgrade $http_upgrade;",
		`        proxy_set_header Connection "upgrade";`,
		"        proxy_read_timeout 60s;",
		"    }",
		reverseProxyEnd,
	}
}

// applyReverseProxy replaces the marked block in every server block with a
// server name, so the HTTP and TLS vhosts both forward to the app.
func applyReverseProxy(config, target string) (string, bool) {
	base := stripMarkedBlock(config, reverseProxyStart, reverseProxyEnd)
	if target == "" {
		return base, base != config
	}
	rule := reverseProxyBlock(target)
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

// SetReverseProxy validates the input, writes the rule and restores the old
// config if nginx rejects the result.
func SetReverseProxy(username, target string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	target, err := ParseProxyTarget(target)
	if err != nil {
		return err
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyReverseProxy(string(data), target)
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
