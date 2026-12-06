package email

import (
	"fmt"
	"os"
	"strings"
)

// Calendar and address book access uses Dovecot's built in DAV plugins.
// The snippet is written to its own file so it never touches other Dovecot
// settings, and it is safe to write again on every setup call.

const (
	davConfigPath   = "/etc/dovecot/conf.d/95-spikster-dav.conf"
	davConfigMarker = "spikster caldav carddav"
	davMaildirRoot  = "/var/mail/vhosts"
)

// davConfigText enables CalDAV and CardDAV on the shared maildir layout.
func davConfigText() string {
	return `# ` + davConfigMarker + `
mail_plugins = $mail_plugins caldav carddav

protocol http {
  mail_plugins = $mail_plugins caldav carddav
}

service http {
  inet_listener http {
    port = 8080
  }
}

plugin {
  caldav_prefetch_method = 0
}

namespace {
  type = private
  separator = /
  prefix =
  inbox = yes
  location = maildir:` + davMaildirRoot + `/%d/%n
  subscriptions = yes
}
`
}

// SetupDav writes the Dovecot DAV config once and leaves an existing config
// with our marker untouched, so a second call is harmless.
func SetupDav() error {
	existing, err := os.ReadFile(davConfigPath)
	if err == nil && strings.Contains(string(existing), davConfigMarker) {
		return nil
	}
	if err != nil && !os.IsNotExist(err) {
		return err
	}
	if err := os.WriteFile(davConfigPath, []byte(davConfigText()), 0644); err != nil {
		return fmt.Errorf("write dovecot dav config: %w", err)
	}
	return nil
}
