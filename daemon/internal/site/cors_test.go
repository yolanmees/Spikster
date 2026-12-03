package site

import (
	"strings"
	"testing"
)

func sampleCors() CorsRule {
	return CorsRule{
		Origins: []string{"https://example.com", "https://app.example.com"},
		Methods: []string{"GET", "POST"},
	}
}

func TestApplyCorsAddsRulesToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyCors(tlsVhost, sampleCors())
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "add_header Access-Control-Allow-Origin https://example.com, https://app.example.com always;") != 2 {
		t.Fatalf("expected one origin rule per server block, got:\n%s", got)
	}
	if strings.Count(got, "add_header Access-Control-Allow-Methods GET, POST always;") != 2 {
		t.Fatalf("expected one method rule per server block, got:\n%s", got)
	}
}

func TestApplyCorsIsIdempotent(t *testing.T) {
	once, _ := applyCors(tlsVhost, sampleCors())
	twice, changed := applyCors(once, sampleCors())
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyCorsReplacesOldRules(t *testing.T) {
	first, _ := applyCors(tlsVhost, sampleCors())
	second, _ := applyCors(first, CorsRule{Origins: []string{"*"}, Methods: []string{"GET"}})
	if strings.Contains(second, "https://example.com") || strings.Contains(second, "POST") {
		t.Fatalf("old CORS rules are still present:\n%s", second)
	}
	if strings.Count(second, "add_header Access-Control-Allow-Origin * always;") != 2 {
		t.Fatalf("new rule is missing:\n%s", second)
	}
}

func TestApplyCorsRemovesRules(t *testing.T) {
	enabled, _ := applyCors(tlsVhost, sampleCors())
	disabled, changed := applyCors(enabled, CorsRule{})
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, corsStart) || strings.Contains(disabled, "Access-Control-Allow") {
		t.Fatalf("markers or rules still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyCorsKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_max_body_size 10M;
    autoindex off;
}
`
	got, changed := applyCors(config, sampleCors())
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "client_max_body_size 10M;") || !strings.Contains(got, "autoindex off;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestApplyCorsSkipsBlocksWithoutServerName(t *testing.T) {
	config := `server {
    listen 80;
    return 404;
}
`
	got, changed := applyCors(config, sampleCors())
	if changed || got != config {
		t.Fatalf("block without server_name must stay unchanged:\n%s", got)
	}
}

func TestParseCorsValidation(t *testing.T) {
	valid, err := ParseCors(`["https://example.com"]`, `["GET","post"]`)
	if err != nil || len(valid.Origins) != 1 || len(valid.Methods) != 2 {
		t.Fatalf("parse = %v, %v", valid, err)
	}

	invalid := [][2]string{
		{`not json`, `["GET"]`},
		{`["example.com"]`, `["GET"]`},
		{`["https://example.com; deny all"]`, `["GET"]`},
		{`["$http_origin"]`, `["GET"]`},
		{`["*", "https://example.com"]`, `["GET"]`},
		{`["https://example.com", "https://example.com"]`, `["GET"]`},
		{`["https://example.com"]`, `["TRACE"]`},
		{`["https://example.com"]`, `["GET; deny all"]`},
		{`["https://example.com"]`, `["GET", "GET"]`},
	}
	for _, pair := range invalid {
		if _, err := ParseCors(pair[0], pair[1]); err == nil {
			t.Fatalf("CORS %s / %s should be rejected", pair[0], pair[1])
		}
	}
}

func TestParseCorsEmptyRuleIsAllowed(t *testing.T) {
	rule, err := ParseCors(`[]`, `[]`)
	if err != nil || len(rule.Origins) != 0 || len(rule.Methods) != 0 {
		t.Fatalf("empty rule = %v, %v", rule, err)
	}
}

func TestCorsHeaderDefaults(t *testing.T) {
	rule := CorsRule{}
	if rule.originValue() != "*" || rule.methodValue() != "GET, POST, OPTIONS" {
		t.Fatalf("defaults = %q / %q", rule.originValue(), rule.methodValue())
	}
}

func TestSetCorsValidatesInput(t *testing.T) {
	if err := SetCors("bad;user", sampleCors()); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
