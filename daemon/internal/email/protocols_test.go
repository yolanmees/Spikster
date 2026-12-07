package email

import (
	"strings"
	"testing"
)

func TestMailProtocolsConfigAlwaysKeepsImap(t *testing.T) {
	config := mailProtocolsConfigText(MailProtocolParams{})
	if !strings.Contains(config, "protocols = imap") {
		t.Fatalf("imap must stay on, got %q", config)
	}
	if strings.Contains(config, "pop3") || strings.Contains(config, "smtp") {
		t.Fatalf("disabled protocols should not be written, got %q", config)
	}
}

func TestMailProtocolsConfigWritesChosenProtocols(t *testing.T) {
	config := mailProtocolsConfigText(MailProtocolParams{POP3: true, SMTP: true, SMTPS: true})
	for _, needle := range []string{"imap", "pop3", "smtp", "submission"} {
		if !strings.Contains(config, needle) {
			t.Errorf("protocol config missing %q", needle)
		}
	}
	if !strings.HasPrefix(config, "# "+mailProtocolsMarker) {
		t.Errorf("marker missing in %q", config)
	}
}

func TestMailProtocolsConfigPathIsDovecotConf(t *testing.T) {
	if !strings.Contains(mailProtocolsConfigPath, "conf.d/") {
		t.Fatalf("path %q is not a Dovecot conf.d file", mailProtocolsConfigPath)
	}
}
