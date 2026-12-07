package email

import (
	"fmt"
	"os"
	"regexp"
	"strings"
)

// Shared mailboxes use Dovecot ACLs on the owner's maildir. A panel user gets
// a master user login so the same account can open the mailbox in Roundcube and
// in any normal IMAP client as "master*owner@example.test".

const (
	aclConfigPath     = "/etc/dovecot/conf.d/90-spikster-acl.conf"
	masterUsersPath   = "/etc/dovecot/master-users"
	aclConfigMarker   = "spikster shared mailbox ACL"
	sharedMaildirRoot = "/var/mail/vhosts"
)

var safeHash = regexp.MustCompile(`^[A-Za-z0-9{}$./=+_-]+$`)

// aclRights maps a panel share level to Dovecot IMAP ACL rights.
func aclRights(access string) ([]string, error) {
	switch strings.ToLower(strings.TrimSpace(access)) {
	case "read":
		return []string{"lookup", "read", "write-seen"}, nil
	case "manage":
		return []string{"lookup", "read", "write", "write-seen", "write-deleted", "insert", "expunge", "create"}, nil
	default:
		return nil, fmt.Errorf("invalid acl access: %s", access)
	}
}

// aclConfigText is the Dovecot snippet that enables ACLs, master users and the
// shared namespace for our /var/mail/vhosts/<domain>/<user> maildir layout.
func aclConfigText() string {
	return `# ` + aclConfigMarker + `
mail_plugins = $mail_plugins acl

passdb {
  driver = passwd-file
  args = ` + masterUsersPath + `
  master = yes
  pass = yes
}

plugin {
  acl = vfile:/etc/dovecot/global-acls:cache_secs=300
}

protocol imap {
  mail_plugins = $mail_plugins imap_acl
}

namespace {
  type = shared
  separator = /
  prefix = Shared/%%u/
  location = maildir:` + sharedMaildirRoot + `/%%d/%%n:INDEX=~/Maildir/shared/%%u
  subscriptions = no
  list = children
}
`
}

// masterUserLine builds one passwd-file entry for a Dovecot master user.
func masterUserLine(email, hash string) (string, error) {
	if err := validateEmail(email); err != nil {
		return "", err
	}
	if hash == "" || !safeHash.MatchString(hash) {
		return "", fmt.Errorf("invalid password hash")
	}
	return fmt.Sprintf("%s:%s", email, hash), nil
}

// SetupAcl writes the Dovecot ACL config once and keeps the master user file
// present with safe permissions. It is safe to call on every share change.
func SetupAcl() error {
	existing, err := os.ReadFile(aclConfigPath)
	if err == nil && strings.Contains(string(existing), aclConfigMarker) {
		return ensureMasterUsersFile()
	}
	if err != nil && !os.IsNotExist(err) {
		return err
	}
	if err := os.WriteFile(aclConfigPath, []byte(aclConfigText()), 0644); err != nil {
		return fmt.Errorf("write dovecot acl config: %w", err)
	}
	return ensureMasterUsersFile()
}

func ensureMasterUsersFile() error {
	f, err := os.OpenFile(masterUsersPath, os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0640)
	if err != nil {
		return fmt.Errorf("dovecot master users: %w", err)
	}
	return f.Close()
}

// SetAcl grants a delegate access to an owner's mailbox.
func SetAcl(owner, delegate, access string) error {
	if err := validateEmail(owner); err != nil {
		return err
	}
	if err := validateEmail(delegate); err != nil {
		return err
	}
	rights, err := aclRights(access)
	if err != nil {
		return err
	}
	if err := SetupAcl(); err != nil {
		return err
	}
	args := []string{"doveadm", "acl", "set", "-u", owner, "user=" + delegate}
	args = append(args, rights...)
	if err := run(args...); err != nil {
		return fmt.Errorf("doveadm acl set: %w", err)
	}
	return nil
}

// DeleteAcl removes all rights a delegate has on an owner's mailbox.
func DeleteAcl(owner, delegate string) error {
	if err := validateEmail(owner); err != nil {
		return err
	}
	if err := validateEmail(delegate); err != nil {
		return err
	}
	if err := SetupAcl(); err != nil {
		return err
	}
	if err := run("doveadm", "acl", "delete", "-u", owner, "user="+delegate); err != nil {
		return fmt.Errorf("doveadm acl delete: %w", err)
	}
	return nil
}

// SetMasterPassword stores the hash a panel user uses to log in as a master
// user. The plain password never reaches the daemon config files.
func SetMasterPassword(email, hash string) error {
	line, err := masterUserLine(email, hash)
	if err != nil {
		return err
	}
	if err := SetupAcl(); err != nil {
		return err
	}
	if err := removeLinesContaining(masterUsersPath, email+":"); err != nil {
		return fmt.Errorf("dovecot master users: %w", err)
	}
	if err := appendLine(masterUsersPath, line); err != nil {
		return fmt.Errorf("dovecot master users: %w", err)
	}
	return nil
}
