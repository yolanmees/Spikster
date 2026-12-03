package site

import (
	"strings"
	"testing"
)

const http3Vhost = `server {
    listen 80;
    server_name example.com;
}

server {
    listen 443 ssl http2; # managed by Certbot
    listen [::]:443 ssl http2;
    server_name example.com;
    root /home/webuser/web/public;
}
`

func TestApplyHttp3AddsQuicToTlsBlockOnly(t *testing.T) {
	got, changed := applyHttp3(http3Vhost, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "    listen 443 quic;") != 1 ||
		strings.Count(got, "    listen [::]:443 quic;") != 1 {
		t.Fatalf("expected one QUIC listen per address family:\n%s", got)
	}
	if !strings.Contains(got, `    add_header Alt-Svc 'h3=":443"; ma=86400' always;`) ||
		!strings.Contains(got, "    http3 on;") {
		t.Fatalf("HTTP/3 directives missing:\n%s", got)
	}
	if strings.Index(got, "listen 80;") > strings.Index(got, http3Start) {
		t.Fatalf("HTTP/3 rules must not be in the HTTP block:\n%s", got)
	}
	if !strings.Contains(got, "listen 443 ssl http2; # managed by Certbot") {
		t.Fatalf("HTTP/2 listen line was changed:\n%s", got)
	}
}

func TestApplyHttp3SkipsIpv6ListenWhenVhostHasNone(t *testing.T) {
	config := `server {
    listen 443 ssl;
    server_name example.com;
}
`
	got, changed := applyHttp3(config, true)
	if !changed || !strings.Contains(got, "    listen 443 quic;") {
		t.Fatalf("expected IPv4 QUIC listen:\n%s", got)
	}
	if strings.Contains(got, "[::]:443 quic") {
		t.Fatalf("IPv6 QUIC listen was added without an IPv6 TLS listen:\n%s", got)
	}
}

func TestApplyHttp3IsIdempotent(t *testing.T) {
	once, _ := applyHttp3(http3Vhost, true)
	twice, changed := applyHttp3(once, true)
	if changed || twice != once {
		t.Fatalf("second enable should not change the config:\n%s", twice)
	}
}

func TestApplyHttp3RoundTripsToOriginal(t *testing.T) {
	enabled, _ := applyHttp3(http3Vhost, true)
	disabled, changed := applyHttp3(enabled, false)
	if !changed || disabled != http3Vhost {
		t.Fatalf("disable did not restore the config:\n%s", disabled)
	}
}

func TestApplyHttp3HandlesMultipleTlsBlocks(t *testing.T) {
	config := http3Vhost + `server {
    listen 443 ssl;
    server_name other.example.com;
}
`
	got, _ := applyHttp3(config, true)
	if strings.Count(got, http3Start) != 2 || strings.Count(got, "    listen 443 quic;") != 2 {
		t.Fatalf("expected one rule per TLS block:\n%s", got)
	}
}

func TestApplyHttp3SkipsHttpOnlyConfig(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
}
`
	got, changed := applyHttp3(config, true)
	if changed || got != config {
		t.Fatalf("HTTP only config must stay unchanged:\n%s", got)
	}
}

func TestSetHttp3ValidatesUsername(t *testing.T) {
	err := SetHttp3("bad;user", true)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
