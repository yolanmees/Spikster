package site

import (
	"strings"
	"testing"
)

const httpVhost = `server {
    listen 80;
    listen [::]:80;
    server_tokens off;
    server_name example.com;
    root /home/webuser/web/public;
    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm-webuser.sock;
    }
}
`

func TestApplyHttpsRedirectAddsRuleToPort80Block(t *testing.T) {
	got, changed := applyHttpsRedirect(httpVhost, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, redirectRule) {
		t.Fatalf("redirect rule missing in config:\n%s", got)
	}
	if strings.Index(got, redirectRule) > strings.Index(got, "root /home") {
		t.Fatalf("redirect must be above the root directive:\n%s", got)
	}
	if strings.Count(got, "server {") != strings.Count(httpVhost, "server {") {
		t.Fatal("server block count changed")
	}
}

func TestApplyHttpsRedirectIsIdempotent(t *testing.T) {
	once, _ := applyHttpsRedirect(httpVhost, true)
	twice, changed := applyHttpsRedirect(once, true)
	if changed {
		t.Fatal("second enable should not change the config")
	}
	if twice != once {
		t.Fatalf("config changed on second enable:\n%s", twice)
	}
	if strings.Count(twice, redirectRule) != 1 {
		t.Fatalf("expected one redirect rule, got %d", strings.Count(twice, redirectRule))
	}
}

func TestApplyHttpsRedirectRemovesRule(t *testing.T) {
	enabled, _ := applyHttpsRedirect(httpVhost, true)
	disabled, changed := applyHttpsRedirect(enabled, false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, redirectRule) || strings.Contains(disabled, redirectStart) {
		t.Fatalf("redirect markers still present:\n%s", disabled)
	}
	if disabled != httpVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyHttpsRedirectSkipsTlsServerBlock(t *testing.T) {
	config := httpVhost + `server {
    listen 443 ssl;
    server_name example.com;
    root /home/webuser/web/public;
}
`
	got, _ := applyHttpsRedirect(config, true)
	first := strings.Index(got, "server {")
	second := strings.Index(got[first+1:], "server {") + first + 1
	if strings.Contains(got[second:], redirectRule) {
		t.Fatalf("redirect must not be added to TLS block:\n%s", got)
	}
}

func TestSetHttpsRedirectValidatesUsername(t *testing.T) {
	err := SetHttpsRedirect("bad;user", true)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
