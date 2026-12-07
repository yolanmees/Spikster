package site

import (
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"strings"
)

// The daemon owns the Cloudflare credentials file. It is written with mode
// 0600 and never passed as a command line argument, so the token cannot show
// up in ps output. Certbot keeps the same file in its renewal config, which
// makes later renewals use DNS validation as well.
var (
	wildcardCertDir       = "/etc/spikster"
	wildcardCertAvailable = "/etc/nginx/sites-available"
	wildcardHookDir       = "/etc/letsencrypt/renewal-hooks/deploy"
	wildcardCertRun       = func(args ...string) error { return run(args...) }
	wildcardCertTest      = func(conf string) error { return run("nginx", "-t") }
	wildcardCertFile      = "certbot-cloudflare.ini"
	wildcardCertStart     = "    # spikster-wildcard-cert-start"
	wildcardCertEnd       = "    # spikster-wildcard-cert-end"
	wildcardCertReload    = func() error { return reloadService("nginx") }
)

const wildcardHookContent = "#!/bin/sh\n# spikster wildcard certificate deployed\n/usr/sbin/nginx -s reload\n"

var cloudflareTokenPattern = regexp.MustCompile(`^[A-Za-z0-9_-]{20,200}$`)

// validateCloudflareToken rejects anything that could break the ini file or
// leak into a log line. Cloudflare API tokens are URL safe base64 strings.
func validateCloudflareToken(token string) error {
	token = strings.TrimSpace(token)
	if !cloudflareTokenPattern.MatchString(token) {
		return fmt.Errorf("invalid cloudflare token")
	}
	return nil
}

// wildcardCertbotArgs builds the certbot command for a wildcard certificate.
// The credentials path is a file argument only. The token itself is never an
// argument and never appears in this list.
func wildcardCertbotArgs(domain, credentials string) []string {
	return []string{
		"certbot", "certonly",
		"--dns-cloudflare",
		"--dns-cloudflare-credentials", credentials,
		"--dns-cloudflare-propagation-seconds", "30",
		"-d", domain,
		"-d", "*." + domain,
		"--non-interactive", "--agree-tos", "--register-unsafely-without-email",
	}
}

// wildcardRenewArgs builds a renewal command that uses the saved certbot
// renewal config. That config keeps the DNS plugin and the root only
// credentials file from the first issuance, so no token is needed here.
func wildcardRenewArgs(domain string) []string {
	return []string{
		"certbot", "renew",
		"--cert-name", domain,
		"--non-interactive",
	}
}

// writeWildcardRenewHook installs a deploy hook that reloads nginx after
// certbot renews a wildcard certificate. Certbot calls deploy hooks only when
// a certificate is actually renewed. Writing the same file again is harmless.
func writeWildcardRenewHook() error {
	if err := os.MkdirAll(wildcardHookDir, 0755); err != nil {
		return err
	}
	path := filepath.Join(wildcardHookDir, "spikster-wildcard")
	if err := os.WriteFile(path, []byte(wildcardHookContent), 0755); err != nil {
		return err
	}
	return os.Chmod(path, 0755)
}

// writeCloudflareCredentials writes a root only ini file for the certbot DNS
// plugin. An existing file is replaced and its mode is reset to 0600.
func writeCloudflareCredentials(token string) (string, error) {
	token = strings.TrimSpace(token)
	if err := validateCloudflareToken(token); err != nil {
		return "", err
	}
	if err := os.MkdirAll(wildcardCertDir, 0755); err != nil {
		return "", err
	}
	path := filepath.Join(wildcardCertDir, wildcardCertFile)
	content := "dns_cloudflare_api_token = " + token + "\n"
	if err := os.WriteFile(path, []byte(content), 0600); err != nil {
		return "", err
	}
	if err := os.Chmod(path, 0600); err != nil {
		return "", err
	}
	return path, nil
}

// wildcardCertConfig serves the issued certificate from a marked TLS server
// block. The plain HTTP block is untouched, and a previous marked block is
// replaced so a reissue stays repeatable.
func wildcardCertConfig(config, domain, livePath string) (string, bool, error) {
	base := stripMarkedBlock(config, wildcardCertStart, wildcardCertEnd)
	serverName := ""
	for _, line := range strings.Split(base, "\n") {
		trimmed := strings.TrimSpace(line)
		if strings.HasPrefix(trimmed, "server_name ") {
			serverName = strings.TrimSuffix(strings.TrimPrefix(trimmed, "server_name "), ";")
			break
		}
	}
	if serverName == "" {
		return "", false, fmt.Errorf("nginx config has no server name")
	}

	block := strings.Join([]string{
		wildcardCertStart,
		"server {",
		"    listen 443 ssl;",
		"    listen [::]:443 ssl;",
		"    server_name " + serverName + " *." + domain + ";",
		"    ssl_certificate " + filepath.Join(livePath, "fullchain.pem") + ";",
		"    ssl_certificate_key " + filepath.Join(livePath, "privkey.pem") + ";",
		"}",
		wildcardCertEnd,
	}, "\n")
	updated := strings.TrimRight(base, "\n") + "\n\n" + block + "\n"
	return updated, updated != config, nil
}

// EnableWildcardSSL issues a certificate for a domain and its leftmost
// wildcard using Cloudflare DNS validation. All input is checked before the
// credentials file is written or certbot is started.
func EnableWildcardSSL(username, domain, token string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := validateDomain(domain); err != nil {
		return err
	}
	if err := validateCloudflareToken(token); err != nil {
		return err
	}

	credentials, err := writeCloudflareCredentials(token)
	if err != nil {
		return err
	}
	livePath := filepath.Join("/etc/letsencrypt/live", domain)
	if err := wildcardCertRun(wildcardCertbotArgs(domain, credentials)...); err != nil {
		return fmt.Errorf("[certbot dns-01] %w", err)
	}
	if err := writeWildcardRenewHook(); err != nil {
		return fmt.Errorf("[renew hook] %w", err)
	}

	available := filepath.Join(wildcardCertAvailable, username+".conf")
	oldConf, err := os.ReadFile(available)
	if err != nil {
		return err
	}
	updated, changed, err := wildcardCertConfig(string(oldConf), domain, livePath)
	if err != nil {
		return err
	}
	rollback := func(cause error) error {
		if changed {
			os.WriteFile(available, oldConf, 0644)
		}
		return cause
	}
	if changed {
		if err := os.WriteFile(available, []byte(updated), 0644); err != nil {
			return rollback(err)
		}
	}
	if err := wildcardCertTest(available); err != nil {
		return rollback(fmt.Errorf("nginx config test failed: %w", err))
	}
	return wildcardCertReload()
}

// RenewWildcardSSL renews a wildcard certificate using the saved certbot
// renewal config. The DNS plugin and credentials file stay on the server, so
// this needs no Cloudflare token from the panel.
func RenewWildcardSSL(domain string) error {
	if err := validateDomain(domain); err != nil {
		return err
	}
	if err := writeWildcardRenewHook(); err != nil {
		return fmt.Errorf("[renew hook] %w", err)
	}
	if err := wildcardCertRun(wildcardRenewArgs(domain)...); err != nil {
		return fmt.Errorf("[certbot renew] %w", err)
	}
	return wildcardCertReload()
}
