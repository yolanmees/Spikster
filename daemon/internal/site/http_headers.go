package site

import (
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	headersStart = "    # spikster-http-headers-start"
	headersEnd   = "    # spikster-http-headers-end"
	maxHeaders   = 20
)

var (
	headerNamePattern  = regexp.MustCompile(`^[A-Za-z0-9!#%&'*+.^_` + "`" + `|~-]{1,64}$`)
	headerValuePattern = regexp.MustCompile(`^[A-Za-z0-9 _.,:=+/()*@<>\[\]|&!'\^%~?-]{1,255}$`)
)

// HttpHeader is one custom response header. Names and values are plain text
// so no nginx directive or variable can be injected through the socket.
type HttpHeader struct {
	Name  string `json:"name"`
	Value string `json:"value"`
}

// ParseHttpHeaders reads the JSON list sent by the panel and validates it.
func ParseHttpHeaders(raw string) ([]HttpHeader, error) {
	var headers []HttpHeader
	if err := json.Unmarshal([]byte(raw), &headers); err != nil {
		return nil, fmt.Errorf("invalid headers JSON: %w", err)
	}
	if len(headers) > maxHeaders {
		return nil, fmt.Errorf("too many headers: %d", len(headers))
	}

	seen := make(map[string]bool, len(headers))
	for _, header := range headers {
		key := strings.ToLower(header.Name)
		if !headerNamePattern.MatchString(header.Name) {
			return nil, fmt.Errorf("invalid header name %q", header.Name)
		}
		if key == "strict-transport-security" {
			return nil, fmt.Errorf("header %q is managed by the security settings", header.Name)
		}
		if !headerValuePattern.MatchString(header.Value) {
			return nil, fmt.Errorf("invalid header value for %q", header.Name)
		}
		if seen[key] {
			return nil, fmt.Errorf("duplicate header name %q", header.Name)
		}
		seen[key] = true
	}

	return headers, nil
}

// headersBlock builds the marked add_header lines for one server block.
func headersBlock(headers []HttpHeader) []string {
	block := []string{headersStart}
	for _, header := range headers {
		block = append(block, fmt.Sprintf("    add_header %s %q always;", header.Name, header.Value))
	}
	return append(block, headersEnd)
}

// applyHttpHeaders replaces the marked block in every server block that has a
// server name, so both the HTTP and the TLS vhost get the headers. Directives
// outside the marked block stay untouched.
func applyHttpHeaders(config string, headers []HttpHeader) (string, bool) {
	base := stripMarkedBlock(config, headersStart, headersEnd)
	if len(headers) == 0 {
		return base, base != config
	}

	rule := headersBlock(headers)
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

// SetHttpHeaders validates the input, writes the headers to the site vhost and
// restores the old config if nginx rejects the result.
func SetHttpHeaders(username string, headers []HttpHeader) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyHttpHeaders(string(data), headers)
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
