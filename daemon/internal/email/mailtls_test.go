package email

import (
	"strings"
	"testing"
)

func TestMailTlsConfigUsesSiteCertificate(t *testing.T) {
	config := mailTlsConfigText("example.test")
	for _, needle := range []string{
		mailTlsConfigMarker + " for example.test",
		"ssl = yes",
		"ssl_cert = </etc/letsencrypt/live/example.test/fullchain.pem",
		"ssl_key = </etc/letsencrypt/live/example.test/privkey.pem",
	} {
		if !strings.Contains(config, needle) {
			t.Errorf("mail tls config missing %q", needle)
		}
	}
}

func TestMailTlsPathsStayUnderLetsEncryptRoot(t *testing.T) {
	cert, key := mailTlsPaths("example.test")
	if cert != "/etc/letsencrypt/live/example.test/fullchain.pem" {
		t.Errorf("certificate path = %q", cert)
	}
	if key != "/etc/letsencrypt/live/example.test/privkey.pem" {
		t.Errorf("key path = %q", key)
	}
	if !strings.Contains(mailTlsConfigPath, "conf.d/") {
		t.Fatalf("mail tls config path %q is not a Dovecot conf.d file", mailTlsConfigPath)
	}
}
