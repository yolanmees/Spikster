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
	davConfigPath       = "/etc/dovecot/conf.d/95-spikster-dav.conf"
	davConfigMarker     = "spikster caldav carddav"
	davMaildirRoot      = "/var/mail/vhosts"
	davNginxAvailable   = "/etc/nginx/sites-available/%s-dav.conf"
	davNginxEnabled     = "/etc/nginx/sites-enabled/%s-dav.conf"
	davCalendarBox      = "Calendar"
	davContactsBox      = "Contacts"
	davHttpProxyAddress = "127.0.0.1:8080"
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

mailbox ` + davCalendarBox + ` {
  special_use = \calendar
}

mailbox ` + davContactsBox + ` {
  special_use = \addressbook
}
`
}

// davDiscoveryConfigText publishes the standard client discovery paths for one
// site domain. Clients only need the site domain and their mailbox login.
func davDiscoveryConfigText(domain string) string {
	return fmt.Sprintf(`# `+davConfigMarker+` discovery for %s
location = /.well-known/caldav {
  return 301 https://$host/caldav/;
}

location = /.well-known/carddav {
  return 301 https://$host/carddav/;
}

location ^~ /caldav/ {
  proxy_pass http://%s/caldav/;
  proxy_set_header Host $host;
  proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
  proxy_set_header X-Forwarded-Proto $scheme;
}

location ^~ /carddav/ {
  proxy_pass http://%s/carddav/;
  proxy_set_header Host $host;
  proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
  proxy_set_header X-Forwarded-Proto $scheme;
}
`, domain, davHttpProxyAddress, davHttpProxyAddress)
}

// davProvisionDirs returns the maildir folders created for a new mailbox.
// Dovecot sees these as the default calendar and address book of the account.
func davProvisionDirs(domain, username string) ([]string, error) {
	if err := validateDomain(domain); err != nil {
		return nil, err
	}
	if err := validateUser(username); err != nil {
		return nil, err
	}
	root := fmt.Sprintf("%s/%s/%s", davMaildirRoot, domain, username)
	var dirs []string
	for _, box := range []string{davCalendarBox, davContactsBox} {
		for _, suffix := range []string{"", "/cur", "/new", "/tmp"} {
			dirs = append(dirs, root+"/"+box+suffix)
		}
	}
	return dirs, nil
}

// ensureDavSubscription adds one mailbox to the Dovecot subscription file.
func ensureDavSubscription(domain, username, box string) error {
	path := fmt.Sprintf("%s/%s/%s/.subscriptions", davMaildirRoot, domain, username)
	data, err := os.ReadFile(path)
	if err != nil && !os.IsNotExist(err) {
		return err
	}
	for _, line := range strings.Split(string(data), "\n") {
		if strings.TrimSpace(line) == box {
			return nil
		}
	}
	return appendLine(path, box)
}

// SetupDav writes the Dovecot DAV config once and leaves an existing config
// with our marker untouched, so a second call is harmless.
func SetupDav() error {
	existing, err := os.ReadFile(davConfigPath)
	if err == nil && strings.Contains(string(existing), davConfigMarker) {
		return run("systemctl", "reload", "dovecot")
	}
	if err != nil && !os.IsNotExist(err) {
		return err
	}
	if err := os.WriteFile(davConfigPath, []byte(davConfigText()), 0644); err != nil {
		return fmt.Errorf("write dovecot dav config: %w", err)
	}
	return run("systemctl", "reload", "dovecot")
}

// SetupDavDiscovery writes the nginx discovery snippet for a site domain and
// enables it. It is safe to call again on every setup from the panel.
func SetupDavDiscovery(domain string) error {
	if err := validateDomain(domain); err != nil {
		return err
	}
	available := fmt.Sprintf(davNginxAvailable, domain)
	enabled := fmt.Sprintf(davNginxEnabled, domain)
	if err := os.WriteFile(available, []byte(davDiscoveryConfigText(domain)), 0644); err != nil {
		return fmt.Errorf("write dav discovery config: %w", err)
	}
	if err := os.Remove(enabled); err != nil && !os.IsNotExist(err) {
		return err
	}
	if err := os.Symlink(available, enabled); err != nil {
		return fmt.Errorf("enable dav discovery config: %w", err)
	}
	if err := run("nginx", "-t"); err != nil {
		return err
	}
	return run("systemctl", "reload", "nginx")
}

// ProvisionDav creates the default calendar and address book for each mailbox
// of a site. Existing folders and subscriptions are left as they are.
func ProvisionDav(domain string, usernames []string) error {
	if err := validateDomain(domain); err != nil {
		return err
	}
	for _, username := range usernames {
		dirs, err := davProvisionDirs(domain, username)
		if err != nil {
			return err
		}
		for _, dir := range dirs {
			if err := os.MkdirAll(dir, 0770); err != nil {
				return fmt.Errorf("create dav mailbox folder: %w", err)
			}
		}
		for _, box := range []string{davCalendarBox, davContactsBox} {
			if err := ensureDavSubscription(domain, username, box); err != nil {
				return fmt.Errorf("subscribe dav mailbox folder: %w", err)
			}
		}
		root := fmt.Sprintf("%s/%s/%s", davMaildirRoot, domain, username)
		if err := run("chown", "-R", "vmail:vmail", root); err != nil {
			return err
		}
	}
	return nil
}
