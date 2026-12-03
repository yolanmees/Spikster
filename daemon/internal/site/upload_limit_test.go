package site

import (
	"strings"
	"testing"
)

func TestApplyUploadLimitAddsRuleToHttpAndTlsBlocks(t *testing.T) {
	config := strings.ReplaceAll(tlsVhost, "    root /home/webuser/web/public;", "    root /home/webuser/web/public;\n    "+uploadLimitRule+" 256M;")
	got, changed := applyUploadLimit(config, "64M")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "client_max_body_size 64M;") != 2 {
		t.Fatalf("expected one rule per server block, got:\n%s", got)
	}
	if strings.Contains(got, uploadLimitRule+" 256M;") {
		t.Fatalf("template limit is still present:\n%s", got)
	}
}

func TestApplyUploadLimitIsIdempotent(t *testing.T) {
	config := strings.ReplaceAll(tlsVhost, "    root /home/webuser/web/public;", "    root /home/webuser/web/public;\n    "+uploadLimitRule+" 256M;")
	once, _ := applyUploadLimit(config, "1G")
	twice, changed := applyUploadLimit(once, "1G")
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyUploadLimitReplacesOldLimit(t *testing.T) {
	config := strings.ReplaceAll(tlsVhost, "    root /home/webuser/web/public;", "    root /home/webuser/web/public;\n    "+uploadLimitRule+" 256M;")
	first, _ := applyUploadLimit(config, "64M")
	second, _ := applyUploadLimit(first, "1G")
	if strings.Contains(second, "client_max_body_size 64M;") {
		t.Fatalf("old limit is still present:\n%s", second)
	}
	if strings.Count(second, "client_max_body_size 1G;") != 2 {
		t.Fatalf("new limit is missing:\n%s", second)
	}
}

func TestApplyUploadLimitRemovesRule(t *testing.T) {
	config := strings.ReplaceAll(tlsVhost, "    root /home/webuser/web/public;", "    root /home/webuser/web/public;\n    "+uploadLimitRule+" 256M;")
	enabled, _ := applyUploadLimit(config, "64M")
	disabled, changed := applyUploadLimit(enabled, "")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, uploadLimitStart) || strings.Contains(disabled, "client_max_body_size 64M;") {
		t.Fatalf("markers or rule still present:\n%s", disabled)
	}
	if disabled != config {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyUploadLimitKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
    autoindex off;
}
`
	got, changed := applyUploadLimit(config, "64M")
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "autoindex off;") || !strings.Contains(got, "root /home/webuser/web/public;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestApplyUploadLimitOnlyTouchesVhostDefaultLine(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_max_body_size 10M;
}
`
	got, changed := applyUploadLimit(config, "64M")
	if changed || got != config {
		t.Fatalf("custom body size must stay unchanged:\n%s", got)
	}
}

func TestNormalizeUploadLimitValidation(t *testing.T) {
	valid, err := normalizeUploadLimit(" 64M ")
	if err != nil || valid != "64M" {
		t.Fatalf("normalize = %q, %v", valid, err)
	}
	if empty, err := normalizeUploadLimit("  "); err != nil || empty != "" {
		t.Fatalf("empty limit = %q, %v", empty, err)
	}

	invalid := []string{"0M", "10000M", "64m", "64MB", "1.5G", "64M; deny all;", "$limit", "64 M"}
	for _, limit := range invalid {
		if _, err := normalizeUploadLimit(limit); err == nil {
			t.Fatalf("limit %q should be rejected", limit)
		}
	}
}

func TestUploadLimitLineForNewVhost(t *testing.T) {
	if got := UploadLimitLine(""); got != "    client_max_body_size 256M;" {
		t.Fatalf("default line = %q", got)
	}
	if got := UploadLimitLine("64M"); !strings.Contains(got, "client_max_body_size 64M;") || !strings.Contains(got, uploadLimitStart) {
		t.Fatalf("marked line = %q", got)
	}
}

func TestSetNginxUploadLimitValidatesInput(t *testing.T) {
	if err := SetNginxUploadLimit("bad;user", "64M"); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := SetNginxUploadLimit("siteuser", "64M; deny all;"); err == nil || !strings.Contains(err.Error(), "invalid upload limit") {
		t.Fatalf("error = %v, want invalid upload limit", err)
	}
}
