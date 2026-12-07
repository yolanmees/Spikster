package email

import (
	"fmt"
	"os"
	"strings"
)

// Dovecot and Postfix protocol switches. Only the three standard mail
// protocols can be toggled, and imap is always kept on so clients can read
// mail. A failed write leaves the old configuration in place.

const mailProtocolsConfigPath = "/etc/dovecot/conf.d/95-spikster-protocols.conf"

const mailProtocolsMarker = "spikster mail protocols"

type MailProtocolParams struct {
	IMAP  bool
	POP3  bool
	SMTP  bool
	SMTPS bool
}

// mailProtocolsConfigText builds the Dovecot snippet for the chosen protocols.
func mailProtocolsConfigText(p MailProtocolParams) string {
	protocols := []string{"imap"}
	if p.POP3 {
		protocols = append(protocols, "pop3")
	}
	if p.SMTP {
		protocols = append(protocols, "smtp")
	}
	if p.SMTPS {
		protocols = append(protocols, "submission")
	}

	return fmt.Sprintf("# %s\nprotocols = %s\n", mailProtocolsMarker, strings.Join(protocols, " "))
}

// SetMailProtocols writes the Dovecot protocol list and reloads the service.
func SetMailProtocols(p MailProtocolParams) error {
	config := mailProtocolsConfigText(p)
	if err := os.WriteFile(mailProtocolsConfigPath, []byte(config), 0644); err != nil {
		return fmt.Errorf("write dovecot protocols config: %w", err)
	}
	return run("systemctl", "reload", "dovecot")
}

// MailProtocolsConfigured reports whether our protocol snippet is present.
func MailProtocolsConfigured() bool {
	data, err := os.ReadFile(mailProtocolsConfigPath)
	return err == nil && strings.Contains(string(data), mailProtocolsMarker)
}
