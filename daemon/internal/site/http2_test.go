package site

import (
	"strings"
	"testing"
)

const http2Vhost = `server {
    listen 80;
    server_name example.com;
}

server {
    listen 443 ssl http2; # managed by Certbot
    listen [::]:443 ssl http2;
    server_name example.com;
}
`

func TestApplyHttp2RemovesFlagFromTlsListenLines(t *testing.T) {
	got, changed := applyHttp2(http2Vhost, false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(got, "http2") {
		t.Fatalf("http2 flag still present:\n%s", got)
	}
	if !strings.Contains(got, "listen 443 ssl; # managed by Certbot") ||
		!strings.Contains(got, "listen [::]:443 ssl;") {
		t.Fatalf("TLS listen lines were not restored:\n%s", got)
	}
	if !strings.Contains(got, "listen 80;") {
		t.Fatalf("plain HTTP vhost was changed:\n%s", got)
	}
}

func TestApplyHttp2AddsFlagToTlsListenLines(t *testing.T) {
	config := strings.ReplaceAll(http2Vhost, " http2", "")
	got, changed := applyHttp2(config, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "listen 443 ssl http2; # managed by Certbot") != 1 ||
		strings.Count(got, "listen [::]:443 ssl http2;") != 1 {
		t.Fatalf("http2 flag missing on a TLS listen line:\n%s", got)
	}
	if strings.Contains(got, "listen 80 http2;") {
		t.Fatalf("http2 flag leaked into the plain HTTP block:\n%s", got)
	}
}

func TestApplyHttp2IsIdempotent(t *testing.T) {
	disabled, _ := applyHttp2(http2Vhost, false)
	again, changed := applyHttp2(disabled, false)
	if changed || again != disabled {
		t.Fatalf("second disable should not change the config:\n%s", again)
	}

	enabled, _ := applyHttp2(http2Vhost, true)
	again, changed = applyHttp2(enabled, true)
	if changed || again != enabled {
		t.Fatalf("second enable should not change the config:\n%s", again)
	}
}

func TestApplyHttp2RoundTripsToOriginal(t *testing.T) {
	disabled, _ := applyHttp2(http2Vhost, false)
	enabled, _ := applyHttp2(disabled, true)
	if enabled != http2Vhost {
		t.Fatalf("config did not return to original:\n%s", enabled)
	}
}

func TestApplyHttp2KeepsOtherDirectives(t *testing.T) {
	got, _ := applyHttp2(http2Vhost, false)
	if !strings.Contains(got, "server_name example.com;") {
		t.Fatalf("unrelated directive was removed:\n%s", got)
	}
}

func TestSetHttp2ValidatesUsername(t *testing.T) {
	err := SetHttp2("bad;user", true)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
