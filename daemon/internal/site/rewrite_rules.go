package site

import (
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	rewriteRulesStart = "    # spikster-rewrite-rules-start"
	rewriteRulesEnd   = "    # spikster-rewrite-rules-end"
	maxRewriteRules   = 20
)

var rewritePathPattern = regexp.MustCompile(`^/[A-Za-z0-9._~/?=&%+-]*$`)

// RewriteRule maps one request path to another path on the same site. Both
// paths are plain paths so no nginx directive or variable can be injected
// through the socket.
type RewriteRule struct {
	Source string `json:"source"`
	Target string `json:"target"`
}

// ParseRewriteRules reads the JSON list sent by the panel and validates it.
func ParseRewriteRules(raw string) ([]RewriteRule, error) {
	var rules []RewriteRule
	if err := json.Unmarshal([]byte(raw), &rules); err != nil {
		return nil, fmt.Errorf("invalid rewrite rules JSON: %w", err)
	}
	if len(rules) > maxRewriteRules {
		return nil, fmt.Errorf("too many rewrite rules: %d", len(rules))
	}

	seen := make(map[string]bool, len(rules))
	for _, item := range rules {
		key := strings.ToLower(item.Source)
		if !rewritePathPattern.MatchString(item.Source) {
			return nil, fmt.Errorf("invalid source path %q", item.Source)
		}
		if !rewritePathPattern.MatchString(item.Target) {
			return nil, fmt.Errorf("invalid target path %q", item.Target)
		}
		if item.Source == item.Target {
			return nil, fmt.Errorf("source and target must differ for %q", item.Source)
		}
		if seen[key] {
			return nil, fmt.Errorf("duplicate source path %q", item.Source)
		}
		seen[key] = true
	}

	return rules, nil
}

// applyRewriteRules replaces the marked block in every server block that has
// a server name, so both the HTTP and the TLS vhost get the rules. Directives
// outside the marked block stay untouched. An empty list removes the block.
func applyRewriteRules(config string, rules []RewriteRule) (string, bool) {
	base := stripMarkedBlock(config, rewriteRulesStart, rewriteRulesEnd)
	if len(rules) == 0 {
		return base, base != config
	}

	block := []string{rewriteRulesStart}
	for _, item := range rules {
		block = append(block, "    rewrite ^"+item.Source+"$ "+item.Target+"? last;")
	}
	block = append(block, rewriteRulesEnd)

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

// SetRewriteRules validates the rules, writes them to the site vhost and
// restores the old config if nginx rejects the result.
func SetRewriteRules(username string, rules []RewriteRule) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	for _, item := range rules {
		if !rewritePathPattern.MatchString(item.Source) || !rewritePathPattern.MatchString(item.Target) {
			return fmt.Errorf("invalid rewrite rule for %s", username)
		}
		if item.Source == item.Target {
			return fmt.Errorf("rewrite rule source and target must differ for %s", username)
		}
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyRewriteRules(string(data), rules)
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
