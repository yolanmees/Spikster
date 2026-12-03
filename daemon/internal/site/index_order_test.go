package site

import (
	"strings"
	"testing"
)

func TestApplyIndexOrderAddsRuleToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyIndexOrder(tlsVhost, "index.php index.html index.htm")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "index index.php index.html index.htm;") != 2 {
		t.Fatalf("expected one rule per server block, got:\n%s", got)
	}
}

func TestApplyIndexOrderIsIdempotent(t *testing.T) {
	once, _ := applyIndexOrder(tlsVhost, "index.php index.html")
	twice, changed := applyIndexOrder(once, "index.php index.html")
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyIndexOrderReplacesOldOrder(t *testing.T) {
	first, _ := applyIndexOrder(tlsVhost, "index.php index.html")
	second, _ := applyIndexOrder(first, "index.html index.php")
	if strings.Contains(second, "index index.php index.html;") {
		t.Fatalf("old order is still present:\n%s", second)
	}
	if strings.Count(second, "index index.html index.php;") != 2 {
		t.Fatalf("new order is missing:\n%s", second)
	}
}

func TestApplyIndexOrderRemovesRule(t *testing.T) {
	enabled, _ := applyIndexOrder(tlsVhost, "index.php index.html")
	disabled, changed := applyIndexOrder(enabled, "")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, indexOrderStart) || strings.Contains(disabled, "index index.php") {
		t.Fatalf("index markers or rule still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyIndexOrderKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_max_body_size 10M;
    autoindex off;
}
`
	got, changed := applyIndexOrder(config, "index.php index.html")
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "client_max_body_size 10M;") || !strings.Contains(got, "autoindex off;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestApplyIndexOrderSkipsBlocksWithoutServerName(t *testing.T) {
	config := `server {
    listen 80;
    return 404;
}
`
	got, changed := applyIndexOrder(config, "index.php")
	if changed || got != config {
		t.Fatalf("block without server_name must stay unchanged:\n%s", got)
	}
}

func TestNormalizeIndexOrderValidation(t *testing.T) {
	valid, err := normalizeIndexOrder("  index.php   INDEX.html  ")
	if err != nil || valid != "index.php INDEX.html" {
		t.Fatalf("normalize = %q, %v", valid, err)
	}
	if empty, err := normalizeIndexOrder("  "); err != nil || empty != "" {
		t.Fatalf("empty order = %q, %v", empty, err)
	}

	invalid := []string{
		"index.php/../../etc/passwd",
		"index.php; deny all;",
		"a b c d e f",
		"index.php INDEX.php",
		"../index.php",
	}
	for _, order := range invalid {
		if _, err := normalizeIndexOrder(order); err == nil {
			t.Fatalf("order %q should be rejected", order)
		}
	}
}

func TestSetIndexOrderValidatesInput(t *testing.T) {
	if err := SetIndexOrder("bad;user", "index.php"); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := SetIndexOrder("siteuser", "../index.php"); err == nil || !strings.Contains(err.Error(), "invalid index file") {
		t.Fatalf("error = %v, want invalid index file", err)
	}
}
