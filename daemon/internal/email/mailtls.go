package email

import (
	"fmt"
	"os"
	"strings"
)

// Mail clients use the same site certificate as webmail and DAV. The daemon
// points Dovecot and Postfix at the Let's Encrypt files of the site domain.

const (
	mailTlsConfigPath   = "/etc/dovecot/conf.d/95-spikster-mail-tls.conf"
	mailTlsConfigMarker = "spikster mail tls"
	mailTlsCertRoot     = "/etc/letsencrypt/live"
)

// mailTlsConfigText returns the Dovecot snippet for one site domain.
func mailTlsConfigText(domain string) string {
	cert, key := mailTlsPaths(domain)
	return fmt.Sprintf(`# %s for %s
ssl = yes
ssl_cert = <%s
ssl_key = <%s
`, mailTlsConfigMarker, domain, cert, key)
}

// mailTlsPaths returns the Let's Encrypt certificate and key for a domain.
func mailTlsPaths(domain string) (string, string) {
	return fmt.Sprintf("%s/%s/fullchain.pem", mailTlsCertRoot, domain),
		fmt.Sprintf("%s/%s/privkey.pem", mailTlsCertRoot, domain)
}

// SetupMailTls applies the site certificate to Dovecot and Postfix. It fails
// before changing any config when the certificate files are not there.
func SetupMailTls(domain string) error {
	if err := validateDomain(domain); err != nil {
		return err
	}
	cert, key := mailTlsPaths(domain)
	for _, path := range []string{cert, key} {
		if _, err := os.Stat(path); err != nil {
			return fmt.Errorf("mail tls certificate file: %w", err)
		}
	}
	if err := os.WriteFile(mailTlsConfigPath, []byte(mailTlsConfigText(domain)), 0644); err != nil {
		return fmt.Errorf("write dovecot mail tls config: %w", err)
	}
	if err := run("postconf", "-e", "smtpd_tls_cert_file="+cert); err != nil {
		return err
	}
	if err := run("postconf", "-e", "smtpd_tls_key_file="+key); err != nil {
		return err
	}
	if err := run("systemctl", "reload", "dovecot"); err != nil {
		return err
	}
	return run("systemctl", "reload", "postfix")
}

// MailTlsConfigured reports whether our Dovecot snippet is present.
func MailTlsConfigured() bool {
	data, err := os.ReadFile(mailTlsConfigPath)
	return err == nil && strings.Contains(string(data), mailTlsConfigMarker)
}
