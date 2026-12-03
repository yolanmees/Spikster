package site

import (
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	indexOrderStart = "    # spikster-index-order-start"
	indexOrderEnd   = "    # spikster-index-order-end"
	maxIndexFiles   = 5
)

var indexFileName = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$`)

// normalizeIndexOrder returns a single space separated list of index file
// names. An empty order means the nginx default. Names are kept simple so a
// site owner cannot inject nginx directives through the socket call.
func normalizeIndexOrder(order string) (string, error) {
	order = strings.TrimSpace(order)
	if order == "" {
		return "", nil
	}

	files := strings.Fields(order)
	if len(files) > maxIndexFiles {
		return "", fmt.Errorf("too many index files, maximum is %d", maxIndexFiles)
	}

	seen := make(map[string]bool, len(files))
	for _, file := range files {
		if !indexFileName.MatchString(file) {
			return "", fmt.Errorf("invalid index file %q", file)
		}
		key := strings.ToLower(file)
		if seen[key] {
			return "", fmt.Errorf("duplicate index file %q", file)
		}
		seen[key] = true
	}

	return strings.Join(files, " "), nil
}

// applyIndexOrder writes a marked index directive into every server block with
// a server_name, so both the HTTP and the TLS vhost are covered. An empty order
// removes the marked block. Custom rules outside the markers stay untouched.
func applyIndexOrder(config, order string) (string, bool) {
	base := stripMarkedBlock(config, indexOrderStart, indexOrderEnd)
	if order == "" {
		return base, base != config
	}

	rule := "    index " + order + ";"
	lines := strings.Split(base, "\n")
	out := make([]string, 0, len(lines)+3)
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
				out = append(out, indexOrderStart, rule, indexOrderEnd)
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

// SetIndexOrder validates the order, writes it to the site vhost and restores
// the old config if nginx rejects the result.
func SetIndexOrder(username, order string) error {
	if err := validateUsername(username); err != nil {
		return err
	}

	normalized, err := normalizeIndexOrder(order)
	if err != nil {
		return err
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyIndexOrder(string(data), normalized)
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
