package site

import (
	"fmt"
	"os"
	"regexp"
	"strings"
)

const documentRootMaxLength = 255

var (
	documentRootSegment = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$`)
	documentRootLine    = regexp.MustCompile(`^ {4}root [^;]+;\s*$`)
)

// normalizeDocumentRoot returns a path inside /home/<user>/web. An empty root
// means the site home itself. Only simple path segments are allowed so a socket
// caller cannot inject nginx directives or escape the home folder.
func normalizeDocumentRoot(root string) (string, error) {
	root = strings.TrimSpace(root)
	if root == "" || root == "/" {
		return "", nil
	}

	root = strings.TrimPrefix(root, "/")
	if len(root) > documentRootMaxLength || strings.Contains(root, `\`) || strings.Contains(root, "..") {
		return "", fmt.Errorf("invalid document root %q", root)
	}

	parts := strings.Split(root, "/")
	for _, part := range parts {
		if part == "" || !documentRootSegment.MatchString(part) {
			return "", fmt.Errorf("invalid document root %q", root)
		}
	}

	return "/" + strings.Join(parts, "/"), nil
}

// applyDocumentRoot rewrites the top level root directive of every server block
// in the site vhost, so the HTTP and TLS vhosts stay in step. Lines inside
// location blocks and custom rules are left alone.
func applyDocumentRoot(config, username, root string) (string, bool) {
	newRoot := "/home/" + username + "/web" + root
	lines := strings.Split(config, "\n")
	changed := false
	for i, line := range lines {
		if !documentRootLine.MatchString(line) {
			continue
		}
		replacement := "    root " + newRoot + ";"
		if line != replacement {
			lines[i] = replacement
			changed = true
		}
	}

	return strings.Join(lines, "\n"), changed
}

// SetDocumentRoot validates the root, writes it to the site vhost and restores
// the old config if nginx rejects the result.
func SetDocumentRoot(username, root string) error {
	if err := validateUsername(username); err != nil {
		return err
	}

	normalized, err := normalizeDocumentRoot(root)
	if err != nil {
		return err
	}

	path := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyDocumentRoot(string(data), username, normalized)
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
