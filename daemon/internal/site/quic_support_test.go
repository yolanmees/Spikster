package site

import (
	"fmt"
	"testing"
)

func TestNginxVersionSupportsQUIC(t *testing.T) {
	cases := []struct {
		name   string
		output string
		want   bool
	}{
		{"nginx with v3 module", "nginx version: nginx/1.27.0\nconfigure arguments: --with-http_v3_module --with-openssl=/src", true},
		{"old build", "nginx version: nginx/1.24.0\nconfigure arguments: --with-http_ssl_module", false},
		{"module in flags", "configure arguments: --with-http_v3", true},
		{"no configure line", "--with-http_v3_module", true},
	}

	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			if got := nginxVersionSupportsQUIC(tc.output); got != tc.want {
				t.Fatalf("nginxVersionSupportsQUIC() = %v, want %v", got, tc.want)
			}
		})
	}
}

func TestVhostUsesQUIC(t *testing.T) {
	enabled, _ := applyHttp3(http3Vhost, true)
	if !VhostUsesQUIC(enabled) {
		t.Fatal("enabled vhost must report QUIC")
	}

	plain, _ := applyHttp3(enabled, false)
	if VhostUsesQUIC(plain) {
		t.Fatal("plain vhost must not report QUIC")
	}

	commented := "server {\n    # listen 443 quic;\n    listen 443 ssl;\n}\n"
	if VhostUsesQUIC(commented) {
		t.Fatal("commented QUIC line must not count")
	}
}

func TestNginxSupportsQUICUsesInstalledBuild(t *testing.T) {
	withNginxVersion(t, "configure arguments: --with-http_v3_module", nil)
	if !NginxSupportsQUIC() {
		t.Fatal("nginx with the v3 module must report QUIC support")
	}

	withNginxVersion(t, "configure arguments: --with-http_ssl_module", nil)
	if NginxSupportsQUIC() {
		t.Fatal("nginx without the v3 module must not report QUIC support")
	}

	withNginxVersion(t, "", fmt.Errorf("nginx missing"))
	if NginxSupportsQUIC() {
		t.Fatal("missing nginx must fail closed")
	}
}
