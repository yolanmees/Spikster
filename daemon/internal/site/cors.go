package site

import (
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	corsStart  = "    # spikster-cors-start"
	corsEnd    = "    # spikster-cors-end"
	maxOrigins = 20
	maxMethods = 8
)

var (
	originPattern = regexp.MustCompile(`^(https?://[A-Za-z0-9.\-:\[\]]+|\*)$`)
	methodPattern = regexp.MustCompile(`^[A-Z]{3,10}$`)
	validMethods  = map[string]bool{
		"GET": true, "POST": true, "PUT": true, "PATCH": true,
		"DELETE": true, "OPTIONS": true, "HEAD": true,
	}
)

// CorsRule holds the allowed origins and methods for one site.
type CorsRule struct {
	Origins []string `json:"origins"`
	Methods []string `json:"methods"`
}

// ParseCors reads the JSON lists sent by the panel and validates them.
func ParseCors(rawOrigins, rawMethods string) (CorsRule, error) {
	var origins []string
	if err := json.Unmarshal([]byte(rawOrigins), &origins); err != nil {
		return CorsRule{}, fmt.Errorf("invalid origins JSON: %w", err)
	}
	var methods []string
	if err := json.Unmarshal([]byte(rawMethods), &methods); err != nil {
		return CorsRule{}, fmt.Errorf("invalid methods JSON: %w", err)
	}
	if len(origins) > maxOrigins {
		return CorsRule{}, fmt.Errorf("too many origins: %d", len(origins))
	}
	if len(methods) > maxMethods {
		return CorsRule{}, fmt.Errorf("too many methods: %d", len(methods))
	}

	wildcard := false
	for _, origin := range origins {
		if !originPattern.MatchString(origin) {
			return CorsRule{}, fmt.Errorf("invalid CORS origin %q", origin)
		}
		if origin == "*" {
			wildcard = true
		}
	}
	if wildcard && len(origins) > 1 {
		return CorsRule{}, fmt.Errorf("wildcard origin cannot be combined with other origins")
	}

	seen := make(map[string]bool, len(origins))
	for _, origin := range origins {
		if seen[origin] {
			return CorsRule{}, fmt.Errorf("duplicate CORS origin %q", origin)
		}
		seen[origin] = true
	}

	normalizedMethods := make([]string, 0, len(methods))
	seenMethods := make(map[string]bool, len(methods))
	for _, method := range methods {
		method = strings.ToUpper(method)
		if !methodPattern.MatchString(method) || !validMethods[method] {
			return CorsRule{}, fmt.Errorf("invalid CORS method %q", method)
		}
		if seenMethods[method] {
			return CorsRule{}, fmt.Errorf("duplicate CORS method %q", method)
		}
		seenMethods[method] = true
		normalizedMethods = append(normalizedMethods, method)
	}

	return CorsRule{Origins: origins, Methods: normalizedMethods}, nil
}

// originValue builds one safe header value. nginx variables and quotes are
// rejected by the origin pattern, so the value can be written as plain text.
func (c CorsRule) originValue() string {
	if len(c.Origins) == 0 {
		return "*"
	}
	return strings.Join(c.Origins, ", ")
}

func (c CorsRule) methodValue() string {
	if len(c.Methods) == 0 {
		return "GET, POST, OPTIONS"
	}
	return strings.Join(c.Methods, ", ")
}

func (c CorsRule) block() []string {
	return []string{
		corsStart,
		"    add_header Access-Control-Allow-Origin " + c.originValue() + " always;",
		"    add_header Access-Control-Allow-Methods " + c.methodValue() + " always;",
		corsEnd,
	}
}

// applyCors replaces the marked block in every server block that has a server
// name, so both the HTTP and TLS vhost get the rules. Directives outside the
// marked block stay untouched. An empty rule removes all CORS headers.
func applyCors(config string, rule CorsRule) (string, bool) {
	base := stripMarkedBlock(config, corsStart, corsEnd)
	if len(rule.Origins) == 0 && len(rule.Methods) == 0 {
		return base, base != config
	}

	block := rule.block()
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

// SetCors validates the rule, writes it to the site vhost and restores the old
// config if nginx rejects the result.
func SetCors(username string, rule CorsRule) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyCors(string(data), rule)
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
