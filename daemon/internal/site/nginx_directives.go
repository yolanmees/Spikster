package site

import (
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	directivesStart = "    # spikster-nginx-directives-start"
	directivesEnd   = "    # spikster-nginx-directives-end"
	maxDirectives   = 20
)

// Only these directives can be set from the panel. Every value must match
// its pattern, so no nginx syntax or variable can be injected through the
// socket. Values are written verbatim as one argument.
var allowedDirectives = map[string]*regexp.Regexp{
	"client_max_body_size": regexp.MustCompile(`^[0-9]+[kKmMgG]?$`),
	"proxy_read_timeout":   regexp.MustCompile(`^[0-9]+[sm]?$`),
	"proxy_send_timeout":   regexp.MustCompile(`^[0-9]+[sm]?$`),
	"send_timeout":         regexp.MustCompile(`^[0-9]+[sm]?$`),
	"keepalive_timeout":    regexp.MustCompile(`^[0-9]+[sm]?$`),
	"types_hash_max_size":  regexp.MustCompile(`^[0-9]+[kKmMgG]?$`),
	"server_tokens":        regexp.MustCompile(`^(?:on|off|build)$`),
	"autoindex":            regexp.MustCompile(`^(?:on|off)$`),
}

// NginxDirective is one extra nginx directive for a site.
type NginxDirective struct {
	Directive string `json:"directive"`
	Value     string `json:"value"`
}

// ParseNginxDirectives reads the JSON list sent by the panel and validates it.
func ParseNginxDirectives(raw string) ([]NginxDirective, error) {
	var directives []NginxDirective
	if err := json.Unmarshal([]byte(raw), &directives); err != nil {
		return nil, fmt.Errorf("invalid directives JSON: %w", err)
	}
	if len(directives) > maxDirectives {
		return nil, fmt.Errorf("too many directives: %d", len(directives))
	}

	seen := make(map[string]bool, len(directives))
	for _, item := range directives {
		pattern, ok := allowedDirectives[item.Directive]
		if !ok {
			return nil, fmt.Errorf("directive %q is not allowed", item.Directive)
		}
		if !pattern.MatchString(item.Value) {
			return nil, fmt.Errorf("invalid value %q for directive %q", item.Value, item.Directive)
		}
		if seen[item.Directive] {
			return nil, fmt.Errorf("duplicate directive %q", item.Directive)
		}
		seen[item.Directive] = true
	}

	return directives, nil
}

// directivesBlock builds the marked lines for one server block.
func directivesBlock(directives []NginxDirective) []string {
	block := []string{directivesStart}
	for _, item := range directives {
		block = append(block, fmt.Sprintf("    %s %s;", item.Directive, item.Value))
	}
	return append(block, directivesEnd)
}

// applyNginxDirectives replaces the marked block in every server block that
// has a server name, so both the HTTP and TLS vhost get the directives.
// Everything outside the marked block stays untouched.
func applyNginxDirectives(config string, directives []NginxDirective) (string, bool) {
	base := stripMarkedBlock(config, directivesStart, directivesEnd)
	if len(directives) == 0 {
		return base, base != config
	}

	rule := directivesBlock(directives)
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

// SetNginxDirectives validates the input, writes the directives to the site
// vhost and restores the old config if nginx rejects the result.
func SetNginxDirectives(username string, directives []NginxDirective) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	for _, item := range directives {
		pattern, ok := allowedDirectives[item.Directive]
		if !ok || !pattern.MatchString(item.Value) {
			return fmt.Errorf("invalid directive %q with value %q", item.Directive, item.Value)
		}
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyNginxDirectives(string(data), directives)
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
