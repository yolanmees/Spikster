package site

import (
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"sort"
	"strings"
)

const (
	errorPagesStart   = "    # spikster-error-pages-start"
	errorPagesEnd     = "    # spikster-error-pages-end"
	errorPagesURI     = "/__spikster_error/"
	maxErrorPageBytes = 64 * 1024
)

var allowedErrorStatuses = map[string]bool{
	"403": true,
	"404": true,
	"500": true,
	"502": true,
	"503": true,
	"504": true,
}

// These paths are variables so tests can use temporary directories.
var (
	errorPagesVhostDir = "/etc/nginx/sites-available"
	errorPagesHomeDir  = "/home"
)

// ParseErrorPages decodes the daemon parameter and rejects unknown status
// codes or oversized pages before anything touches the filesystem.
func ParseErrorPages(raw string) (map[string]string, error) {
	pages := map[string]string{}
	if err := json.Unmarshal([]byte(raw), &pages); err != nil {
		return nil, fmt.Errorf("invalid error pages JSON: %w", err)
	}
	if err := validateErrorPages(pages); err != nil {
		return nil, err
	}
	return pages, nil
}

func validateErrorPages(pages map[string]string) error {
	for code, html := range pages {
		if !allowedErrorStatuses[code] {
			return fmt.Errorf("invalid error page status %q", code)
		}
		if html == "" {
			return fmt.Errorf("error page %s is empty", code)
		}
		if len(html) > maxErrorPageBytes {
			return fmt.Errorf("error page %s is too large", code)
		}
	}
	return nil
}

// errorPageBlock builds the marked nginx directives for one server block.
// The pages are static files outside the web root, and the internal locations
// cannot be requested directly by a visitor.
func errorPageBlock(username string, pages map[string]string) []string {
	codes := make([]string, 0, len(pages))
	for code := range pages {
		codes = append(codes, code)
	}
	sort.Strings(codes)

	block := []string{
		errorPagesStart,
		"    fastcgi_intercept_errors on;",
	}
	for _, code := range codes {
		uri := errorPagesURI + code + ".html"
		block = append(block,
			fmt.Sprintf("    error_page %s %s;", code, uri),
			fmt.Sprintf("    location = %s {", uri),
			"        internal;",
			fmt.Sprintf("        alias %s/%s/.spikster/errors/%s.html;", errorPagesHomeDir, username, code),
			"    }",
		)
	}
	return append(block, errorPagesEnd)
}

// applyErrorPages replaces the marked block in every server block that has a
// server_name. Directives outside the marked block are left untouched.
func applyErrorPages(config, username string, pages map[string]string) (string, bool) {
	lines := strings.Split(config, "\n")

	cleaned := make([]string, 0, len(lines))
	skip := false
	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == strings.TrimSpace(errorPagesStart) {
			skip = true
			continue
		}
		if skip {
			if trimmed == strings.TrimSpace(errorPagesEnd) {
				skip = false
			}
			continue
		}
		cleaned = append(cleaned, line)
	}

	base := strings.Join(cleaned, "\n")
	if len(pages) == 0 {
		return base, base != config
	}

	block := errorPageBlock(username, pages)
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

// writeErrorPageFiles writes each page to a temporary file and renames it
// into place. Stale pages for removed status codes are deleted.
func writeErrorPageFiles(username string, pages map[string]string) error {
	dir := filepath.Join(errorPagesHomeDir, username, ".spikster", "errors")
	if err := os.MkdirAll(dir, 0755); err != nil {
		return err
	}

	for code, html := range pages {
		tmp, err := os.CreateTemp(dir, code+"-*.tmp")
		if err != nil {
			return err
		}
		if _, err := tmp.WriteString(html); err != nil {
			tmp.Close()
			os.Remove(tmp.Name())
			return err
		}
		if err := tmp.Chmod(0644); err != nil {
			tmp.Close()
			os.Remove(tmp.Name())
			return err
		}
		if err := tmp.Close(); err != nil {
			os.Remove(tmp.Name())
			return err
		}
		if err := os.Rename(tmp.Name(), filepath.Join(dir, code+".html")); err != nil {
			os.Remove(tmp.Name())
			return err
		}
	}

	for code := range allowedErrorStatuses {
		if _, ok := pages[code]; ok {
			continue
		}
		if err := os.Remove(filepath.Join(dir, code+".html")); err != nil && !os.IsNotExist(err) {
			return err
		}
	}
	return nil
}

// SetErrorPages writes the HTML files and updates the marked nginx block.
// A failed nginx test restores the old vhost.
func SetErrorPages(username string, pages map[string]string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := validateErrorPages(pages); err != nil {
		return err
	}
	if err := writeErrorPageFiles(username, pages); err != nil {
		return fmt.Errorf("write error pages: %w", err)
	}

	path := filepath.Join(errorPagesVhostDir, username+".conf")
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	updated, changed := applyErrorPages(string(data), username, pages)
	if changed {
		if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
			return err
		}
	}
	if err := run("nginx", "-t"); err != nil {
		if changed {
			os.WriteFile(path, data, 0644)
		}
		return fmt.Errorf("nginx config test failed: %w", err)
	}
	return reloadService("nginx")
}
