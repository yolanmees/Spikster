package site

import (
	"strings"
	"testing"
)

const canonicalVhost = `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
}
server {
    listen 443 ssl;
    server_name example.com;
    root /home/webuser/web/public;
}
`

func TestApplyCanonicalHostAddsRuleToEveryServerBlock(t *testing.T) {
	got, changed := applyCanonicalHost(canonicalVhost, "example.com")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, canonicalStart) != 2 {
		t.Fatalf("expected one block per server, got %d:\n%s", strings.Count(got, canonicalStart), got)
	}
	if !strings.Contains(got, "if ($host = www.example.com) { return 301 $scheme://example.com$request_uri; }") {
		t.Fatalf("expected www to redirect to bare host:\n%s", got)
	}
	if strings.Index(got, canonicalStart) > strings.Index(got, "root /home") {
		t.Fatalf("canonical block must be above root:\n%s", got)
	}
}

func TestApplyCanonicalHostUsesWwwAsTarget(t *testing.T) {
	got, _ := applyCanonicalHost(canonicalVhost, "www.example.com")
	if !strings.Contains(got, "if ($host = example.com) { return 301 $scheme://www.example.com$request_uri; }") {
		t.Fatalf("expected bare host to redirect to www:\n%s", got)
	}
}

func TestApplyCanonicalHostIsIdempotent(t *testing.T) {
	once, _ := applyCanonicalHost(canonicalVhost, "example.com")
	twice, changed := applyCanonicalHost(once, "example.com")
	if changed || twice != once {
		t.Fatalf("second apply should not change the config:\n%s", twice)
	}
}

func TestApplyCanonicalHostRemovesRule(t *testing.T) {
	enabled, _ := applyCanonicalHost(canonicalVhost, "example.com")
	disabled, changed := applyCanonicalHost(enabled, "")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, canonicalStart) || strings.Contains(disabled, canonicalEnd) {
		t.Fatalf("canonical markers still present:\n%s", disabled)
	}
	if disabled != canonicalVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyCanonicalHostDoesNotTouchAliases(t *testing.T) {
	got, _ := applyCanonicalHost(canonicalVhost, "example.com")
	if strings.Contains(got, "old.example.com") || strings.Count(got, "if ($host =") != 2 {
		t.Fatalf("only the www form should redirect:\n%s", got)
	}
}

func TestSetCanonicalHostValidatesInput(t *testing.T) {
	if err := SetCanonicalHost("bad;user", "example.com"); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := SetCanonicalHost("webuser", "bad;domain"); err == nil || !strings.Contains(err.Error(), "invalid domain") {
		t.Fatalf("error = %v, want invalid domain", err)
	}
}
