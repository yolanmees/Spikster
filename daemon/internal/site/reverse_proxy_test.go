package site

import (
	"strings"
	"testing"
)

func TestParseProxyTargetAcceptsLocalTargets(t *testing.T) {
	for raw, want := range map[string]string{
		"http://127.0.0.1:3000":  "http://127.0.0.1:3000",
		"http://localhost:8080":  "http://localhost:8080",
		"https://[::1]:8443":     "https://[::1]:8443",
		"http://127.0.0.1":       "http://127.0.0.1:80",
		"  http://127.0.0.2:9  ": "http://127.0.0.2:9",
		"":                       "",
	} {
		got, err := ParseProxyTarget(raw)
		if err != nil || got != want {
			t.Errorf("ParseProxyTarget(%q) = %q, %v; want %q", raw, got, err, want)
		}
	}
}

func TestParseProxyTargetRejectsInjectionAndRemoteHosts(t *testing.T) {
	for _, raw := range []string{
		"http://example.com:3000",
		"ftp://127.0.0.1:3000",
		"http://127.0.0.1:3000/app",
		"http://user@127.0.0.1:3000",
		"http://127.0.0.1:3000?x=1",
		"http://127.0.0.1:3000; rm -rf /",
		"http://127.0.0.1:70000",
		"http://127.0.0.1:0",
	} {
		if _, err := ParseProxyTarget(raw); err == nil {
			t.Errorf("ParseProxyTarget(%q) should fail", raw)
		}
	}
}

func TestReverseProxyBlockUsesParsedTargetOnly(t *testing.T) {
	block := strings.Join(reverseProxyBlock("http://127.0.0.1:3000"), "\n")
	if !strings.Contains(block, "        proxy_pass http://127.0.0.1:3000;") {
		t.Fatalf("proxy_pass is missing:\n%s", block)
	}
	if !strings.Contains(block, "        proxy_set_header Upgrade $http_upgrade;") {
		t.Fatalf("websocket upgrade header is missing:\n%s", block)
	}
	if !strings.Contains(block, `        proxy_set_header Connection "upgrade";`) {
		t.Fatalf("websocket connection header is missing:\n%s", block)
	}
	if strings.Contains(block, "rm -rf") {
		t.Fatalf("unexpected text in block:\n%s", block)
	}
}

func TestApplyReverseProxyAddsRulesToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyReverseProxy(tlsVhost, "http://127.0.0.1:3000")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "        proxy_pass http://127.0.0.1:3000;") != 2 {
		t.Fatalf("expected one proxy rule per server block, got:\n%s", got)
	}
}

func TestApplyReverseProxyIsIdempotent(t *testing.T) {
	once, _ := applyReverseProxy(tlsVhost, "http://127.0.0.1:3000")
	twice, changed := applyReverseProxy(once, "http://127.0.0.1:3000")
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyReverseProxyReplacesOldTarget(t *testing.T) {
	first, _ := applyReverseProxy(tlsVhost, "http://127.0.0.1:3000")
	second, _ := applyReverseProxy(first, "http://localhost:8080")
	if strings.Contains(second, "127.0.0.1:3000") {
		t.Fatalf("old target is still present:\n%s", second)
	}
	if !strings.Contains(second, "        proxy_pass http://localhost:8080;") {
		t.Fatalf("new target is missing:\n%s", second)
	}
}

func TestApplyReverseProxyRemovesRules(t *testing.T) {
	enabled, _ := applyReverseProxy(tlsVhost, "http://127.0.0.1:3000")
	disabled, changed := applyReverseProxy(enabled, "")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, reverseProxyStart) || strings.Contains(disabled, "proxy_pass") {
		t.Fatalf("markers or rules still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyReverseProxyKeepsOtherDirectives(t *testing.T) {
	got, changed := applyReverseProxy(tlsVhost, "http://127.0.0.1:3000")
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "listen 443 ssl http2; # managed by Certbot") {
		t.Fatalf("existing directives were removed:\n%s", got)
	}
}
