package site

import (
	"strings"
	"testing"
)

func TestApplyProxyHeadersAddsRulesToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyProxyHeaders(tlsVhost, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "proxy_set_header Host $host;") != 2 {
		t.Fatalf("expected one header block per server block, got:\n%s", got)
	}
	if !strings.Contains(got, "proxy_set_header X-Real-IP $remote_addr;") ||
		!strings.Contains(got, "proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;") ||
		!strings.Contains(got, "proxy_set_header X-Forwarded-Proto $scheme;") {
		t.Fatalf("proxy headers are missing:\n%s", got)
	}
}

func TestApplyProxyHeadersIsIdempotent(t *testing.T) {
	once, _ := applyProxyHeaders(tlsVhost, true)
	twice, changed := applyProxyHeaders(once, true)
	if changed || twice != once {
		t.Fatalf("second enable should not change the config:\n%s", twice)
	}
}

func TestApplyProxyHeadersRemovesRules(t *testing.T) {
	enabled, _ := applyProxyHeaders(tlsVhost, true)
	disabled, changed := applyProxyHeaders(enabled, false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, proxyHeadersStart) || strings.Contains(disabled, "proxy_set_header") {
		t.Fatalf("markers or rules still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyProxyHeadersKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_max_body_size 10M;
    autoindex off;
}
`
	got, changed := applyProxyHeaders(config, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "client_max_body_size 10M;") || !strings.Contains(got, "autoindex off;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestApplyProxyHeadersSkipsBlocksWithoutServerName(t *testing.T) {
	config := `server {
    listen 80;
    return 404;
}
`
	got, changed := applyProxyHeaders(config, true)
	if changed || got != config {
		t.Fatalf("block without server_name must stay unchanged:\n%s", got)
	}
}

func TestApplyProxyHeadersHandlesMultipleTlsBlocks(t *testing.T) {
	config := tlsVhost + `server {
    listen 443 ssl;
    server_name other.example.com;
}
`
	got, _ := applyProxyHeaders(config, true)
	if strings.Count(got, "proxy_set_header Host $host;") != 3 {
		t.Fatalf("expected one block per server, got:\n%s", got)
	}
}

func TestSetProxyHeadersValidatesUsername(t *testing.T) {
	err := SetProxyHeaders("bad;user", true)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
