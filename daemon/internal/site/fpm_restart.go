package site

import (
	"fmt"
	"os"
)

// ReloadSitePHP reloads the FPM service for the PHP version of one site.
// The pool file must exist on disk, so a stale site cannot reload a version.
func ReloadSitePHP(username, php string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if !rePHPVersion.MatchString(php) {
		return fmt.Errorf("invalid PHP version")
	}

	path := fmt.Sprintf("/etc/php/%s/fpm/pool.d/%s.conf", php, username)
	if _, err := os.Stat(path); err != nil {
		return fmt.Errorf("php pool not found: %w", err)
	}

	return ReloadPHP(Site{Username: username, PHP: php})
}
