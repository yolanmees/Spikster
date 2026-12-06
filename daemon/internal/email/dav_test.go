package email

import (
	"strings"
	"testing"
)

func TestDavConfigEnablesCaldavAndCarddav(t *testing.T) {
	config := davConfigText()
	for _, needle := range []string{
		davConfigMarker,
		"caldav",
		"carddav",
		"protocol http",
		"inet_listener http",
		davMaildirRoot,
	} {
		if !strings.Contains(config, needle) {
			t.Errorf("dav config missing %q", needle)
		}
	}
}

func TestDavConfigUsesOwnFile(t *testing.T) {
	if davConfigPath == aclConfigPath {
		t.Fatal("dav config must not share the acl config file")
	}
	if !strings.Contains(davConfigPath, "conf.d/") {
		t.Fatalf("dav config path %q is not a Dovecot conf.d file", davConfigPath)
	}
}

func TestDavConfigMarksDefaultMailboxes(t *testing.T) {
	config := davConfigText()
	for _, needle := range []string{
		"mailbox " + davCalendarBox + " {",
		`special_use = \calendar`,
		"mailbox " + davContactsBox + " {",
		`special_use = \addressbook`,
	} {
		if !strings.Contains(config, needle) {
			t.Errorf("dav config missing %q", needle)
		}
	}
}

func TestDavDiscoveryConfigPublishesClientPaths(t *testing.T) {
	config := davDiscoveryConfigText("example.test")
	for _, needle := range []string{
		"discovery for example.test",
		"location = /.well-known/caldav",
		"return 301 https://$host/caldav/;",
		"location = /.well-known/carddav",
		"return 301 https://$host/carddav/;",
		"location ^~ /caldav/",
		"location ^~ /carddav/",
		"proxy_pass http://" + davHttpProxyAddress + "/caldav/;",
		"proxy_set_header X-Forwarded-Proto $scheme;",
	} {
		if !strings.Contains(config, needle) {
			t.Errorf("dav discovery config missing %q", needle)
		}
	}
}

func TestDavProvisionDirsCreatesBothDefaultFolders(t *testing.T) {
	dirs, err := davProvisionDirs("example.test", "alice")
	if err != nil {
		t.Fatalf("davProvisionDirs error = %v", err)
	}
	want := []string{
		"/var/mail/vhosts/example.test/alice/Calendar",
		"/var/mail/vhosts/example.test/alice/Calendar/cur",
		"/var/mail/vhosts/example.test/alice/Calendar/new",
		"/var/mail/vhosts/example.test/alice/Calendar/tmp",
		"/var/mail/vhosts/example.test/alice/Contacts",
		"/var/mail/vhosts/example.test/alice/Contacts/cur",
		"/var/mail/vhosts/example.test/alice/Contacts/new",
		"/var/mail/vhosts/example.test/alice/Contacts/tmp",
	}
	if len(dirs) != len(want) {
		t.Fatalf("dav folders = %v, want %v", dirs, want)
	}
	for i, dir := range want {
		if dirs[i] != dir {
			t.Errorf("dav folder %d = %q, want %q", i, dirs[i], dir)
		}
	}
}

func TestDavProvisionDirsRejectsUnsafeNames(t *testing.T) {
	if _, err := davProvisionDirs("bad;domain", "alice"); err == nil {
		t.Error("expected an unsafe domain to be rejected")
	}
	if _, err := davProvisionDirs("example.test", "../admin"); err == nil {
		t.Error("expected an unsafe username to be rejected")
	}
}
