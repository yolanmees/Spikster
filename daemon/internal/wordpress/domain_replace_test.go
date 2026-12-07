package wordpress

import (
	"strings"
	"testing"
)

func TestValidateDomain(t *testing.T) {
	for _, domain := range []string{"example.com", "www.example.co.uk", "a-b.example.com"} {
		if err := validateDomain(domain); err != nil {
			t.Errorf("validateDomain(%q) = %v, want nil", domain, err)
		}
	}
	for _, domain := range []string{
		"https://example.com", "example.com/path", "user@example.com",
		"example.com:443", "localhost", "", "bad..example.com", "-bad.example.com",
		strings.Repeat("a", 254),
	} {
		if err := validateDomain(domain); err == nil {
			t.Errorf("validateDomain(%q) = nil, want rejection", domain)
		}
	}
}

func TestBuildDomainReplaceArgs(t *testing.T) {
	args := buildDomainReplaceArgs("/usr/local/bin/wp", "/home/user/site", "old.example.com", "new.example.com", true)
	want := []string{
		"-u", "www-data", "/usr/local/bin/wp", "search-replace",
		"old.example.com", "new.example.com", "--all-tables", "--precise",
		"--skip-columns=guid", "--path=/home/user/site", "--allow-root", "--dry-run",
	}
	if len(args) != len(want) {
		t.Fatalf("args = %v, want %v", args, want)
	}
	for i := range want {
		if args[i] != want[i] {
			t.Errorf("args[%d] = %q, want %q", i, args[i], want[i])
		}
	}

	applied := buildDomainReplaceArgs("/usr/local/bin/wp", "/home/user/site", "old.example.com", "new.example.com", false)
	if strings.Contains(strings.Join(applied, " "), "--dry-run") {
		t.Errorf("applied args still contain --dry-run: %v", applied)
	}
}

func TestDomainReplaceRejectsUnsafeInput(t *testing.T) {
	for _, tc := range []struct{ from, to string }{
		{"https://old.example.com", "new.example.com"},
		{"old.example.com", "new.example.com; id"},
		{"old.example.com", "old.example.com"},
	} {
		if _, _, err := DomainReplace("webuser", "/home/webuser/site", tc.from, tc.to, true); err == nil {
			t.Errorf("DomainReplace(%q, %q) = nil, want rejection", tc.from, tc.to)
		}
	}

	if _, _, err := DomainReplace("webuser", "/etc/site", "old.example.com", "new.example.com", true); err == nil {
		t.Error("DomainReplace with path outside /home = nil, want rejection")
	}
}
