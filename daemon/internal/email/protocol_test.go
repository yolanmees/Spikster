package email

import (
	"strings"
	"testing"
)

func TestProtocolConfigListsEnabledProtocols(t *testing.T) {
	config := protocolConfigText(true, false)
	for _, needle := range []string{mailProtocolsConfigMarker, "protocols = lmtp http imap"} {
		if !strings.Contains(config, needle) {
			t.Errorf("protocol config missing %q", needle)
		}
	}
	if strings.Contains(config, "pop3") {
		t.Errorf("protocol config should not list pop3: %q", config)
	}
}

func TestProtocolConfigKeepsDeliveryAndDav(t *testing.T) {
	config := protocolConfigText(false, false)
	for _, needle := range []string{"lmtp", "http"} {
		if !strings.Contains(config, needle) {
			t.Errorf("protocol config missing %q", needle)
		}
	}
}

func TestSmtpAuthFollowsSwitch(t *testing.T) {
	if smtpAuthValue(true) != "yes" || smtpAuthValue(false) != "no" {
		t.Errorf("unexpected smtp auth values: %q %q", smtpAuthValue(true), smtpAuthValue(false))
	}
}

func TestSetProtocolsRefusesAllOff(t *testing.T) {
	if err := SetProtocols(false, false, false); err == nil {
		t.Fatal("all protocols off should be rejected")
	}
}
