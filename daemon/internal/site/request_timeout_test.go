package site

import (
	"strings"
	"testing"
)

func TestApplyRequestTimeoutAddsRulesToBothServerBlocks(t *testing.T) {
	config := strings.ReplaceAll(tlsVhost, "    root /home/webuser/web/public;", "    root /home/webuser/web/public;\n    "+defaultTimeoutLine)
	got, changed := applyRequestTimeout(config, 120)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "client_body_timeout 120s;") != 2 || strings.Count(got, "fastcgi_read_timeout 120s;") != 2 {
		t.Fatalf("expected one rule per server block, got:\n%s", got)
	}
	if strings.Contains(got, defaultTimeoutLine) {
		t.Fatalf("template default is still present:\n%s", got)
	}
}

func TestApplyRequestTimeoutIsIdempotent(t *testing.T) {
	config := strings.ReplaceAll(tlsVhost, "    root /home/webuser/web/public;", "    root /home/webuser/web/public;\n    "+defaultTimeoutLine)
	once, _ := applyRequestTimeout(config, 60)
	twice, changed := applyRequestTimeout(once, 60)
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyRequestTimeoutReplacesOldTimeout(t *testing.T) {
	config := strings.ReplaceAll(tlsVhost, "    root /home/webuser/web/public;", "    root /home/webuser/web/public;\n    "+defaultTimeoutLine)
	first, _ := applyRequestTimeout(config, 60)
	second, _ := applyRequestTimeout(first, 300)
	if strings.Contains(second, "client_body_timeout 60s;") || strings.Contains(second, "fastcgi_read_timeout 60s;") {
		t.Fatalf("old timeout is still present:\n%s", second)
	}
	if strings.Count(second, "client_body_timeout 300s;") != 2 {
		t.Fatalf("new timeout is missing:\n%s", second)
	}
}

func TestApplyRequestTimeoutRemovesRule(t *testing.T) {
	config := strings.ReplaceAll(tlsVhost, "    root /home/webuser/web/public;", "    root /home/webuser/web/public;\n    "+defaultTimeoutLine)
	enabled, _ := applyRequestTimeout(config, 120)
	disabled, changed := applyRequestTimeout(enabled, 0)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, requestTimeoutStart) || strings.Contains(disabled, "fastcgi_read_timeout") {
		t.Fatalf("markers or rules are still present:\n%s", disabled)
	}
	if disabled != config {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyRequestTimeoutKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
    autoindex off;
}
`
	got, changed := applyRequestTimeout(config, 120)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "autoindex off;") || !strings.Contains(got, "root /home/webuser/web/public;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestApplyRequestTimeoutOnlyTouchesVhostDefaultLine(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_body_timeout 10s;
}
`
	got, changed := applyRequestTimeout(config, 120)
	if changed || got != config {
		t.Fatalf("custom timeout must stay unchanged:\n%s", got)
	}
}

func TestNormalizeRequestTimeoutValidation(t *testing.T) {
	valid, err := normalizeRequestTimeout(" 120s ")
	if err != nil || valid != 120 {
		t.Fatalf("normalize = %d, %v", valid, err)
	}
	if empty, err := normalizeRequestTimeout("  "); err != nil || empty != 0 {
		t.Fatalf("empty timeout = %d, %v", empty, err)
	}

	invalid := []string{"0", "9", "301", "1000", "1.5", "120x", "120; deny all;", "$timeout", "120 s"}
	for _, timeout := range invalid {
		if _, err := normalizeRequestTimeout(timeout); err == nil {
			t.Fatalf("timeout %q should be rejected", timeout)
		}
	}
}

func TestRequestTimeoutLineForNewVhost(t *testing.T) {
	if got := RequestTimeoutLine(0); got != "    client_body_timeout 60s;" {
		t.Fatalf("default line = %q", got)
	}
	if got := RequestTimeoutLine(120); !strings.Contains(got, "client_body_timeout 120s;") || !strings.Contains(got, requestTimeoutStart) {
		t.Fatalf("marked line = %q", got)
	}
}

func TestSetRequestTimeoutValidatesInput(t *testing.T) {
	if err := SetRequestTimeout("bad;user", "120"); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := SetRequestTimeout("siteuser", "120; deny all;"); err == nil || !strings.Contains(err.Error(), "invalid request timeout") {
		t.Fatalf("error = %v, want invalid request timeout", err)
	}
}
