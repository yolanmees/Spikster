package site

import (
	"strings"
	"testing"
)

const tlsVhost = `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
}

server {
    listen 443 ssl http2; # managed by Certbot
    server_name example.com;
    root /home/webuser/web/public;
}
`

func TestApplyHstsAddsHeaderToTlsBlockOnly(t *testing.T) {
	got, changed := applyHsts(tlsVhost, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, hstsRule) != 1 {
		t.Fatalf("expected one HSTS rule, got:\n%s", got)
	}
	if strings.Index(got, "listen 80;") > strings.Index(got, hstsRule) {
		t.Fatalf("HSTS rule must not be in the HTTP block:\n%s", got)
	}
	tls := strings.Index(got, "listen 443 ssl http2;")
	if tls < 0 || strings.Index(got[tls:], hstsRule) > strings.Index(got[tls:], "root /home") {
		t.Fatalf("HSTS rule must sit between listen and root in the TLS block:\n%s", got)
	}
}

func TestApplyHstsIsIdempotent(t *testing.T) {
	once, _ := applyHsts(tlsVhost, true)
	twice, changed := applyHsts(once, true)
	if changed {
		t.Fatal("second enable should not change the config")
	}
	if twice != once {
		t.Fatalf("config changed on second enable:\n%s", twice)
	}
}

func TestApplyHstsRemovesRule(t *testing.T) {
	enabled, _ := applyHsts(tlsVhost, true)
	disabled, changed := applyHsts(enabled, false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, hstsRule) || strings.Contains(disabled, hstsStart) {
		t.Fatalf("HSTS markers still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyHstsSkipsHttpOnlyConfig(t *testing.T) {
	got, changed := applyHsts(httpVhost, true)
	if changed || got != httpVhost {
		t.Fatalf("HTTP only config must stay unchanged:\n%s", got)
	}
}

func TestApplyHstsUsesIpv6TlsListen(t *testing.T) {
	config := `server {
    listen [::]:443 ssl;
    server_name example.com;
}
`
	got, changed := applyHsts(config, true)
	if !changed || !strings.Contains(got, hstsRule) {
		t.Fatalf("expected HSTS rule for IPv6 TLS listen:\n%s", got)
	}
}

func TestApplyHstsHandlesMultipleServerBlocks(t *testing.T) {
	config := tlsVhost + `server {
    listen 443 ssl;
    server_name other.example.com;
}
`
	got, _ := applyHsts(config, true)
	if strings.Count(got, hstsRule) != 2 {
		t.Fatalf("expected one rule per TLS block, got:\n%s", got)
	}
}

func TestSetHstsValidatesUsername(t *testing.T) {
	err := SetHsts("bad;user", true, DefaultHstsMaxAge)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}

func TestApplyHstsWithCustomMaxAge(t *testing.T) {
	got, changed := applyHstsWithMaxAge(tlsVhost, true, 600)
	if !changed {
		t.Fatal("expected config to change")
	}
	rule := hstsRuleFor(600)
	if strings.Count(got, rule) != 1 {
		t.Fatalf("expected one HSTS rule with a 600 second max age, got:\n%s", got)
	}
	if strings.Contains(got, hstsRule) {
		t.Fatalf("old max age rule still present:\n%s", got)
	}
	again, changed := applyHstsWithMaxAge(got, true, 1200)
	if !changed || !strings.Contains(again, hstsRuleFor(1200)) || strings.Contains(again, rule) {
		t.Fatalf("max age change did not replace the rule:\n%s", again)
	}
}

func TestSetHstsRejectsBadMaxAge(t *testing.T) {
	for _, maxAge := range []int{-1, MaxHstsMaxAge + 1} {
		err := SetHsts("webuser", true, maxAge)
		if err == nil || !strings.Contains(err.Error(), "invalid HSTS max age") {
			t.Fatalf("SetHsts(%d) error = %v, want invalid HSTS max age", maxAge, err)
		}
	}
}
