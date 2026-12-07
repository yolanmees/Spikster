package email

import (
	"fmt"
	"os"
	"strings"
)

// Mail protocol control changes the Dovecot listener list and Postfix
// authenticated submission. The snippet lives in its own file so other
// Dovecot settings and the DAV config stay untouched.

const (
	mailProtocolsConfigPath   = "/etc/dovecot/conf.d/95-spikster-protocols.conf"
	mailProtocolsConfigMarker = "spikster mail protocols"
)

// protocolConfigText lists the enabled Dovecot protocols. LMTP is always on
// for local mail delivery and http is always on for CalDAV and CardDAV.
func protocolConfigText(imap, pop3 bool) string {
	protocols := []string{"lmtp", "http"}
	if imap {
		protocols = append(protocols, "imap")
	}
	if pop3 {
		protocols = append(protocols, "pop3")
	}
	return fmt.Sprintf("# %s\nprotocols = %s\n", mailProtocolsConfigMarker, strings.Join(protocols, " "))
}

// smtpAuthValue turns off remote authenticated submission when SMTP is off.
// Local sendmail from web apps keeps working and inbound mail stays open.
func smtpAuthValue(smtp bool) string {
	if smtp {
		return "yes"
	}
	return "no"
}

// SetProtocols applies the wanted protocol switches on the mail server.
func SetProtocols(imap, pop3, smtp bool) error {
	if !imap && !pop3 && !smtp {
		return fmt.Errorf("at least one mail protocol must stay enabled")
	}
	if err := os.WriteFile(mailProtocolsConfigPath, []byte(protocolConfigText(imap, pop3)), 0644); err != nil {
		return fmt.Errorf("write dovecot protocols config: %w", err)
	}
	if err := run("postconf", "-e", "smtpd_sasl_auth_enable="+smtpAuthValue(smtp)); err != nil {
		return err
	}
	if err := run("systemctl", "reload", "dovecot"); err != nil {
		return err
	}
	return run("systemctl", "reload", "postfix")
}
