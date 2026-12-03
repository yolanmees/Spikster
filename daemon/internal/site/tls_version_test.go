package site

import (
	"strings"
	"testing"
)

func TestApplyMinTlsVersionAddsRuleToTlsBlockOnly(t *testing.T) {
	got, changed := applyMinTlsVersion(tlsVhost, "1.2")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, minTlsRule("1.2")) != 1 {
		t.Fatalf("expected one protocol rule, got:\n%s", got)
	}
	if strings.Index(got, "listen 80;") > strings.Index(got, minTlsRule("1.2")) {
		t.Fatalf("protocol rule must not be in the HTTP block:\n%s", got)
	}
}

func TestApplyMinTlsVersionUsesTls13OnlyWhenAsked(t *testing.T) {
	got, _ := applyMinTlsVersion(tlsVhost, "1.3")
	if !strings.Contains(got, minTlsRule("1.3")) || strings.Contains(got, "TLSv1.2") {
		t.Fatalf("expected TLS 1.3 only, got:\n%s", got)
	}
}

func TestApplyMinTlsVersionIsIdempotent(t *testing.T) {
	once, _ := applyMinTlsVersion(tlsVhost, "1.2")
	twice, changed := applyMinTlsVersion(once, "1.2")
	if changed || twice != once {
		t.Fatalf("second set must not change the config:\n%s", twice)
	}
}

func TestApplyMinTlsVersionReplacesOldRule(t *testing.T) {
	old, _ := applyMinTlsVersion(tlsVhost, "1.2")
	updated, _ := applyMinTlsVersion(old, "1.3")
	if strings.Contains(updated, "TLSv1.2") || strings.Count(updated, "ssl_protocols") != 1 {
		t.Fatalf("old rule was not replaced:\n%s", updated)
	}
}

func TestApplyMinTlsVersionResetsToDefault(t *testing.T) {
	enabled, _ := applyMinTlsVersion(tlsVhost, "1.3")
	reset, changed := applyMinTlsVersion(enabled, "")
	if !changed {
		t.Fatal("expected config to change")
	}
	if reset != tlsVhost || strings.Contains(reset, minTlsStart) {
		t.Fatalf("markers still present after reset:\n%s", reset)
	}
}

func TestApplyMinTlsVersionSkipsHttpOnlyConfig(t *testing.T) {
	got, changed := applyMinTlsVersion(httpVhost, "1.2")
	if changed || got != httpVhost {
		t.Fatalf("HTTP only config must stay unchanged:\n%s", got)
	}
}

func TestApplyMinTlsVersionHandlesMultipleServerBlocks(t *testing.T) {
	config := tlsVhost + `server {
    listen 443 ssl;
    server_name other.example.com;
}
`
	got, _ := applyMinTlsVersion(config, "1.2")
	if strings.Count(got, minTlsRule("1.2")) != 2 {
		t.Fatalf("expected one rule per TLS block, got:\n%s", got)
	}
}

func TestApplyMinTlsVersionKeepsHstsRule(t *testing.T) {
	withHsts, _ := applyHsts(tlsVhost, true)
	withTls, _ := applyMinTlsVersion(withHsts, "1.3")
	if !strings.Contains(withTls, hstsRule) || !strings.Contains(withTls, minTlsRule("1.3")) {
		t.Fatalf("both rules must survive together:\n%s", withTls)
	}

	reset, _ := applyMinTlsVersion(withTls, "")
	if !strings.Contains(reset, hstsRule) || strings.Contains(reset, minTlsStart) {
		t.Fatalf("reset must keep HSTS and drop TLS markers:\n%s", reset)
	}
}

func TestSetMinTlsVersionValidatesInput(t *testing.T) {
	if err := SetMinTlsVersion("bad;user", "1.2"); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := SetMinTlsVersion("webuser", "1.1"); err == nil || !strings.Contains(err.Error(), "invalid TLS version") {
		t.Fatalf("error = %v, want invalid TLS version", err)
	}
}
