package site

import (
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	mimeTypesStart = "    # spikster-mime-types-start"
	mimeTypesEnd   = "    # spikster-mime-types-end"
	maxMimeTypes   = 20
)

var (
	mimeExtensionPattern = regexp.MustCompile(`^[A-Za-z0-9_-]{1,32}$`)
	mimeTypePattern      = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9+._-]{0,127}/[A-Za-z0-9][A-Za-z0-9+._-]{0,127}$`)
)

// MimeType maps one file extension to a response content type. Extensions
// and types are plain text so no nginx directive can be injected through the
// socket.
type MimeType struct {
	Extension string `json:"extension"`
	Type      string `json:"type"`
}

// ParseMimeTypes reads the JSON list sent by the panel and validates it.
func ParseMimeTypes(raw string) ([]MimeType, error) {
	var types []MimeType
	if err := json.Unmarshal([]byte(raw), &types); err != nil {
		return nil, fmt.Errorf("invalid MIME types JSON: %w", err)
	}
	if len(types) > maxMimeTypes {
		return nil, fmt.Errorf("too many MIME types: %d", len(types))
	}

	seen := make(map[string]bool, len(types))
	for _, item := range types {
		key := strings.ToLower(item.Extension)
		if !mimeExtensionPattern.MatchString(item.Extension) {
			return nil, fmt.Errorf("invalid extension %q", item.Extension)
		}
		if !mimeTypePattern.MatchString(item.Type) {
			return nil, fmt.Errorf("invalid MIME type %q for extension %q", item.Type, item.Extension)
		}
		if seen[key] {
			return nil, fmt.Errorf("duplicate extension %q", item.Extension)
		}
		seen[key] = true
	}

	return types, nil
}

// mimeTypesBlock builds a marked block. The shipped mime.types file is
// included first so all default mappings stay available to the site. The
// custom types block then adds to that map instead of replacing it.
func mimeTypesBlock(types []MimeType) []string {
	block := []string{mimeTypesStart, "    include /etc/nginx/mime.types;", "    types {"}
	for _, item := range types {
		block = append(block, fmt.Sprintf("        %s %s;", item.Type, item.Extension))
	}
	return append(block, "    }", mimeTypesEnd)
}

// applyMimeTypes replaces the marked block in every server block that has a
// server name, so both the HTTP and the TLS vhost get the mappings. Directives
// outside the marked block stay untouched.
func applyMimeTypes(config string, types []MimeType) (string, bool) {
	base := stripMarkedBlock(config, mimeTypesStart, mimeTypesEnd)
	if len(types) == 0 {
		return base, base != config
	}

	rule := mimeTypesBlock(types)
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

// SetMimeTypes validates the input, writes the mappings to the site vhost and
// restores the old config if nginx rejects the result.
func SetMimeTypes(username string, types []MimeType) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	for _, item := range types {
		if !mimeExtensionPattern.MatchString(item.Extension) {
			return fmt.Errorf("invalid extension %q", item.Extension)
		}
		if !mimeTypePattern.MatchString(item.Type) {
			return fmt.Errorf("invalid MIME type %q for extension %q", item.Type, item.Extension)
		}
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyMimeTypes(string(data), types)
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
