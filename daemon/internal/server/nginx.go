package server

import (
	"fmt"
	"os"
	"os/exec"
	"strings"
)

// nginxTestCommand keeps the config check fixed. No panel input reaches the command.
var nginxTestCommand = func() ([]byte, error) {
	return exec.Command("nginx", "-t").CombinedOutput()
}

// TestNginxConfig runs nginx -t and returns its output. A broken config is
// reported with the nginx output so the panel can show the exact error.
func TestNginxConfig() (string, error) {
	out, err := nginxTestCommand()
	text := strings.TrimSpace(string(out))
	if err != nil {
		if text == "" {
			return "", fmt.Errorf("nginx config test failed")
		}

		return text, fmt.Errorf("nginx config test failed: %s", text)
	}

	return text, nil
}

// ApplyPanelDomainRestrict writes the default vhost for the panel domain lock.
// Empty domain means open mode.
func ApplyPanelDomainRestrict(domain string) error {
	path := "/etc/nginx/sites-available/panel-default"
	var content string
	if domain == "" {
		content = "server {\n    listen 80 default_server;\n    listen [::]:80 default_server;\n    server_name _;\n    root /var/www/spikster/public;\n    index index.php;\n    location / { try_files $uri $uri/ /index.php?$query_string; }\n    location ~ \\.php$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:/var/run/php/php8.4-fpm.sock; }\n}\n"
	} else {
		content = "server {\n    listen 80 default_server;\n    listen [::]:80 default_server;\n    server_name _;\n    location /.well-known/acme-challenge/ { root /var/www/letsencrypt; }\n    return 444;\n}\nserver {\n    listen 80;\n    listen [::]:80;\n    server_name " + domain + ";\n    root /var/www/spikster/public;\n    index index.php;\n    location / { try_files $uri $uri/ /index.php?$query_string; }\n    location ~ \\.php$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:/var/run/php/php8.4-fpm.sock; }\n}\n"
	}
	if err := os.WriteFile(path, []byte(content), 0644); err != nil {
		return err
	}
	// reload nginx
	return exec.Command("systemctl", "reload", "nginx").Run()
}
