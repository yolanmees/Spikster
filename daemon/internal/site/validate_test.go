package site

import (
	"strings"
	"testing"
)

func TestValidateUsername(t *testing.T) {
	valid := []string{"ab", "webuser", "a_1", "user_123", strings.Repeat("a", 32)}
	for _, u := range valid {
		if err := validateUsername(u); err != nil {
			t.Errorf("validateUsername(%q) = %v, want nil", u, err)
		}
	}
	invalid := []string{
		"", "a", "Admin", "1user", "user-name", "user;id", "user'quote",
		"user name", "user\n", strings.Repeat("a", 33), "../etc",
	}
	for _, u := range invalid {
		if err := validateUsername(u); err == nil {
			t.Errorf("validateUsername(%q) = nil, want error", u)
		}
	}
}

func TestValidateDomain(t *testing.T) {
	for _, d := range []string{"example.com", "a", "sub.example.co.uk", "site-test.local"} {
		if err := validateDomain(d); err != nil {
			t.Errorf("validateDomain(%q) = %v, want nil", d, err)
		}
	}
	for _, d := range []string{"", "-bad.com", "bad..com", "bad;com", "bad path.com"} {
		if err := validateDomain(d); err == nil {
			t.Errorf("validateDomain(%q) = nil, want error", d)
		}
	}
}

func TestValidateSite(t *testing.T) {
	ok := Site{Username: "webuser", Domain: "example.com", DBName: "webuser_db"}
	if err := ValidateSite(ok); err != nil {
		t.Errorf("ValidateSite(valid) = %v, want nil", err)
	}
	bad := []Site{
		{Username: "bad;user"},
		{Username: "webuser", Domain: "bad;domain"},
		{Username: "webuser", DBName: "bad-db"},
	}
	for _, s := range bad {
		if err := ValidateSite(s); err == nil {
			t.Errorf("ValidateSite(%+v) = nil, want error", s)
		}
	}
}

func TestValidatePassword(t *testing.T) {
	if err := validatePassword("long-enough-pass"); err != nil {
		t.Errorf("validatePassword(valid) = %v, want nil", err)
	}
	for _, pass := range []string{"", "one\ntwo", "one:two", "one\rtwo"} {
		if err := validatePassword(pass); err == nil {
			t.Errorf("validatePassword(%q) = nil, want error", pass)
		}
	}
}
