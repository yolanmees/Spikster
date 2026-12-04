package site

import (
	"bytes"
	"fmt"
	"html"
	"os"
	"path/filepath"
	"strings"
	"text/template"
)

// Paths and reload are variables so tests can use a temporary directory
// without touching a real nginx install.
var (
	parkingAvailableDir = "/etc/nginx/sites-available"
	parkingEnabledDir   = "/etc/nginx/sites-enabled"
	parkingRootDir      = "/var/www/spikster/parking"
	parkingReload       = func() error { return reloadService("nginx") }
)

const parkingTpl = `server {
    listen 80;
    listen [::]:80;
    server_tokens off;
    server_name {{.Domain}};
    root {{.Root}};
    index index.html;
    location / { try_files $uri $uri/ =404; }
}
`

const parkingPageTpl = `<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{.Domain}} is parked</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #fafafa; color: #18181b; display: grid; place-items: center; min-height: 60vh; margin: 0; }
        main { text-align: center; padding: 2rem; }
        h1 { font-size: 1.5rem; }
        p { color: #52525b; }
    </style>
</head>
<body>
    <main>
        <h1>{{.Domain}} is parked</h1>
        <p>This domain is hosted by Spikster. Please check back later.</p>
    </main>
</body>
</html>
`

type parkingData struct {
	Domain string
	Root   string
}

// parkingConfigName keeps a validated domain safe to use as a file name.
func parkingConfigName(domain string) string {
	return "parking_" + strings.ReplaceAll(strings.ToLower(domain), ".", "_")
}

func renderParkingConfig(domain string) (string, error) {
	if err := validateDomain(domain); err != nil {
		return "", err
	}
	tmpl, err := template.New("parking").Parse(parkingTpl)
	if err != nil {
		return "", err
	}
	data := parkingData{
		Domain: domain,
		Root:   filepath.Join(parkingRootDir, parkingConfigName(domain)),
	}
	var buf bytes.Buffer
	if err := tmpl.Execute(&buf, data); err != nil {
		return "", err
	}
	return buf.String(), nil
}

func renderParkingPage(domain string) (string, error) {
	if err := validateDomain(domain); err != nil {
		return "", err
	}
	tmpl, err := template.New("page").Parse(parkingPageTpl)
	if err != nil {
		return "", err
	}
	data := parkingData{Domain: html.EscapeString(domain)}
	var buf bytes.Buffer
	if err := tmpl.Execute(&buf, data); err != nil {
		return "", err
	}
	return buf.String(), nil
}

// CreateParking writes a static vhost and page for a domain that has no site.
// A failed reload removes the new files so a broken config is never left live.
func CreateParking(domain string) error {
	if err := validateDomain(domain); err != nil {
		return err
	}
	name := parkingConfigName(domain)
	root := filepath.Join(parkingRootDir, name)
	if err := os.MkdirAll(root, 0755); err != nil {
		return err
	}
	page, err := renderParkingPage(domain)
	if err != nil {
		return err
	}
	if err := os.WriteFile(filepath.Join(root, "index.html"), []byte(page), 0644); err != nil {
		return err
	}
	config, err := renderParkingConfig(domain)
	if err != nil {
		return err
	}
	available := filepath.Join(parkingAvailableDir, name+".conf")
	if err := os.WriteFile(available, []byte(config), 0644); err != nil {
		return err
	}
	enabled := filepath.Join(parkingEnabledDir, name+".conf")
	os.Remove(enabled)
	if err := os.Symlink(available, enabled); err != nil {
		os.Remove(available)
		return err
	}
	if err := parkingReload(); err != nil {
		os.Remove(enabled)
		os.Remove(available)
		return fmt.Errorf("nginx reload failed: %w", err)
	}
	return nil
}

// DeleteParking removes the parking vhost. Missing files are fine so a
// repeated purpose change never fails on an already removed vhost.
func DeleteParking(domain string) error {
	if err := validateDomain(domain); err != nil {
		return err
	}
	name := parkingConfigName(domain)
	for _, path := range []string{
		filepath.Join(parkingEnabledDir, name+".conf"),
		filepath.Join(parkingAvailableDir, name+".conf"),
	} {
		if err := os.Remove(path); err != nil && !os.IsNotExist(err) {
			return err
		}
	}
	return parkingReload()
}
