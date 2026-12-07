package site

import (
	"fmt"
	"os"
	"regexp"
	"strings"
)

const (
	opcacheStart = "# spikster opcache"
	opcacheEnd   = "# end spikster opcache"
)

var rePHPVersion = regexp.MustCompile(`^[0-9]+\.[0-9]+$`)

// applyOpcache replaces the managed OPcache block in an FPM pool file. The
// marked block is the only part of the pool file that this function changes.
func applyOpcache(config string, enabled bool) (string, bool) {
	lines := strings.Split(strings.TrimRight(config, "\n"), "\n")
	out := make([]string, 0, len(lines)+4)
	inBlock := false

	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == opcacheStart {
			inBlock = true
			continue
		}
		if inBlock && trimmed == opcacheEnd {
			inBlock = false
			continue
		}
		if inBlock {
			continue
		}
		out = append(out, line)
	}

	for len(out) > 0 && strings.TrimSpace(out[len(out)-1]) == "" {
		out = out[:len(out)-1]
	}

	if enabled {
		out = append(out,
			opcacheStart,
			"php_admin_value[opcache.enable] = 1",
			"php_admin_value[opcache.validate_timestamps] = 1",
			opcacheEnd,
		)
	}

	updated := strings.Join(out, "\n") + "\n"
	return updated, updated != config
}

// SetOpcache writes the OPcache switch to one site pool and reloads PHP FPM.
// A failed reload restores the old pool file.
func SetOpcache(username, php string, enabled bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if !rePHPVersion.MatchString(php) {
		return fmt.Errorf("invalid PHP version")
	}

	path := fmt.Sprintf("/etc/php/%s/fpm/pool.d/%s.conf", php, username)
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}

	updated, changed := applyOpcache(string(data), enabled)
	if !changed {
		return nil
	}
	if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
		return err
	}
	if err := reloadService("php" + php + "-fpm"); err != nil {
		os.WriteFile(path, data, 0644)
		return fmt.Errorf("reload php-fpm: %w", err)
	}

	return nil
}
