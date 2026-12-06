package email

import (
	"strings"
	"testing"
)

func TestAclRights(t *testing.T) {
	read, err := aclRights("READ")
	if err != nil {
		t.Fatalf("aclRights(read) error = %v", err)
	}
	if !contains(read, "read") || contains(read, "insert") || contains(read, "expunge") {
		t.Fatalf("read rights = %v, want read only", read)
	}

	manage, err := aclRights("manage")
	if err != nil {
		t.Fatalf("aclRights(manage) error = %v", err)
	}
	for _, right := range []string{"read", "write", "insert", "expunge", "create"} {
		if !contains(manage, right) {
			t.Errorf("manage rights = %v, missing %s", manage, right)
		}
	}

	if _, err := aclRights("admin"); err == nil {
		t.Fatal("expected an invalid access level to be rejected")
	}
}

func TestMasterUserLine(t *testing.T) {
	line, err := masterUserLine("user@example.test", "{BCRYPT}$2y$10$abcDefGHI")
	if err != nil {
		t.Fatalf("masterUserLine error = %v", err)
	}
	if line != "user@example.test:{BCRYPT}$2y$10$abcDefGHI" {
		t.Fatalf("master user line = %q", line)
	}

	for _, tc := range []struct{ email, hash string }{
		{"bad;user@example.test", "{BCRYPT}$2y$10$abc"},
		{"user@example.test", "hash\nwith:newline"},
		{"user@example.test", ""},
	} {
		if _, err := masterUserLine(tc.email, tc.hash); err == nil {
			t.Errorf("expected %q %q to be rejected", tc.email, tc.hash)
		}
	}
}

func TestAclConfigEnablesSharedMailboxes(t *testing.T) {
	config := aclConfigText()
	for _, needle := range []string{
		aclConfigMarker,
		"mail_plugins = $mail_plugins acl",
		"master = yes",
		"prefix = Shared/%%u/",
		sharedMaildirRoot,
	} {
		if !strings.Contains(config, needle) {
			t.Errorf("acl config missing %q", needle)
		}
	}
}

func contains(values []string, want string) bool {
	for _, value := range values {
		if value == want {
			return true
		}
	}
	return false
}
