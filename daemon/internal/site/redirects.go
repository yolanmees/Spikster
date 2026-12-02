package site

import (
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	redirectsStart   = "    # spikster-redirects-start"
	redirectsEnd     = "    # spikster-redirects-end"
	maxRedirectRules = 50
)

// Sources and targets are limited to characters that are safe inside an nginx
// location and return directive. Query strings are never part of a target, so
// the original query can always be appended by nginx.
var (
	reRedirectSource = regexp.MustCompile(`^/[a-zA-Z0-9._~%/-]{0,254}\*?$`)
	reRedirectTarget = regexp.MustCompile(`^(?:/|https?://)[a-zA-Z0-9._~%/:&=+@-]{0,499}$`)
)

// RedirectRule is one URL redirect. Source starts with a slash and may end in
// a star to match everything below that path. Type is 301 or 302.
type RedirectRule struct {
	Source string `json:"source"`
	Target string `json:"target"`
	Type   int    `json:"type"`
}

// ParseRedirects decodes the daemon parameter and rejects unsafe values before
// anything touches the nginx config.
func ParseRedirects(raw string) ([]RedirectRule, error) {
	var rules []RedirectRule
	if err := json.Unmarshal([]byte(raw), &rules); err != nil {
		return nil, fmt.Errorf("invalid redirects JSON: %w", err)
	}
	if len(rules) > maxRedirectRules {
		return nil, fmt.Errorf("too many redirect rules: %d", len(rules))
	}

	seen := make(map[string]bool, len(rules))
	for _, rule := range rules {
		if err := validateRedirectRule(rule); err != nil {
			return nil, err
		}
		if seen[rule.Source] {
			return nil, fmt.Errorf("duplicate redirect source %q", rule.Source)
		}
		seen[rule.Source] = true
	}

	return rules, nil
}

func validateRedirectRule(rule RedirectRule) error {
	if !reRedirectSource.MatchString(rule.Source) {
		return fmt.Errorf("invalid redirect source %q", rule.Source)
	}
	if !reRedirectTarget.MatchString(rule.Target) {
		return fmt.Errorf("invalid redirect target %q", rule.Target)
	}
	if rule.Type != 301 && rule.Type != 302 {
		return fmt.Errorf("invalid redirect type %d, want 301 or 302", rule.Type)
	}
	return nil
}

// redirectsBlock builds the marked nginx directives. Exact sources use a
// location match. A trailing star uses a regex location with a named capture
// so the rest of the path is kept. The query is always preserved.
func redirectsBlock(rules []RedirectRule) []string {
	block := []string{redirectsStart}

	for _, rule := range rules {
		if strings.HasSuffix(rule.Source, "*") {
			prefix := strings.TrimSuffix(rule.Source, "*")
			pattern := "^" + regexp.QuoteMeta(prefix) + "(?<spikster_rest>.*)$"
			block = append(block, fmt.Sprintf(
				"    location ~ %s { return %d %s$spikster_rest$is_args$args; }",
				pattern, rule.Type, rule.Target,
			))
			continue
		}

		block = append(block, fmt.Sprintf(
			"    location = %s { return %d %s$is_args$args; }",
			rule.Source, rule.Type, rule.Target,
		))
	}

	return append(block, redirectsEnd)
}

// applyRedirects replaces the marked block in every server block that has a
// server_name. Directives outside the marked block are left untouched.
func applyRedirects(config string, rules []RedirectRule) (string, bool) {
	lines := strings.Split(config, "\n")

	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(redirectsStart) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(redirectsEnd) {
				skip = false
			}
			continue
		}
		cleaned = append(cleaned, line)
	}

	base := strings.Join(cleaned, "\n")
	if len(rules) == 0 {
		return base, base != config
	}

	block := redirectsBlock(rules)
	out := make([]string, 0, len(cleaned)+len(block))
	inServer := false
	depth := 0
	inserted := false
	for _, line := range cleaned {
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

// SetRedirects writes the redirects into the site vhost. A failed nginx test
// restores the old config.
func SetRedirects(username string, rules []RedirectRule) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	for _, rule := range rules {
		if err := validateRedirectRule(rule); err != nil {
			return err
		}
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyRedirects(string(data), rules)
	if changed {
		if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
			return err
		}
	}
	// Always test, even when the marked block is unchanged. A broken vhost
	// must be reported instead of being accepted as a successful update.
	if err := run("nginx", "-t"); err != nil {
		if changed {
			os.WriteFile(path, data, 0644)
		}
		return fmt.Errorf("nginx config test failed: %w", err)
	}
	return reloadService("nginx")
}
