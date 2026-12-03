package site

import (
	"fmt"
	"os"
	"regexp"
)

// rePreviewPHP allows only a plain PHP version such as 8.4 or 8.5. This value
// ends up in a socket path, so it must never contain nginx syntax.
var rePreviewPHP = regexp.MustCompile(`^[0-9]\.[0-9]$`)

const previewPortMin = 8100

// validatePreviewPort keeps the generated port in a range that does not
// collide with the panel, ssh or normal web traffic.
func validatePreviewPort(port int) error {
	if port < previewPortMin || port > 65535 {
		return fmt.Errorf("invalid preview port %d: must be %d to 65535", port, previewPortMin)
	}
	return nil
}

// previewVhost builds a small http only vhost for the site. It shares the
// site PHP pool and custom rules, but listens on its own port so no DNS change
// is needed to view the site.
func previewVhost(s Site, port int) string {
	return fmt.Sprintf(`server {
    listen %d;
    listen [::]:%d;
    server_tokens off;
    server_name _;
    root %s;
    access_log /home/%s/log/preview-access.log;
    error_log /home/%s/log/preview-error.log;
    include /etc/nginx/spikster/%s.conf;
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php%s-fpm-%s.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
`, port, port, s.WebRoot(), s.Username, s.Username, s.Username, s.PHP, s.Username)
}

func previewPaths(username string) (string, string) {
	base := "spikster-preview-" + username
	return "/etc/nginx/sites-available/" + base + ".conf", "/etc/nginx/sites-enabled/" + base + ".conf"
}

// SetPreview writes or removes the preview vhost and checks nginx before
// reloading. A failed check restores the previous files. Port 0 disables it.
func SetPreview(s Site, port int) error {
	if err := validateUsername(s.Username); err != nil {
		return err
	}
	if !rePreviewPHP.MatchString(s.PHP) {
		return fmt.Errorf("invalid php version %q", s.PHP)
	}
	if port != 0 {
		if err := validatePreviewPort(port); err != nil {
			return err
		}
	}

	available, enabled := previewPaths(s.Username)
	old, readErr := os.ReadFile(available)
	_, lstatErr := os.Lstat(enabled)
	hadFile := readErr == nil
	wasEnabled := lstatErr == nil

	if port == 0 {
		os.Remove(available)
		os.Remove(enabled)
	} else {
		if err := os.MkdirAll("/etc/nginx/sites-available", 0755); err != nil {
			return err
		}
		if err := os.WriteFile(available, []byte(previewVhost(s, port)), 0644); err != nil {
			return err
		}
		os.Remove(enabled)
		if err := os.Symlink(available, enabled); err != nil {
			return err
		}
	}

	if err := run("nginx", "-t"); err != nil {
		if hadFile {
			os.WriteFile(available, old, 0644)
		} else {
			os.Remove(available)
		}
		os.Remove(enabled)
		if wasEnabled {
			os.Symlink(available, enabled)
		}
		return fmt.Errorf("nginx config test failed: %w", err)
	}

	return reloadService("nginx")
}
