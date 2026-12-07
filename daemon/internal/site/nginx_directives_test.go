package site

import (
	"strings"
	"testing"
)

func sampleDirectives() []NginxDirective {
	return []NginxDirective{
		{Directive: "client_max_body_size", Value: "10M"},
		{Directive: "autoindex", Value: "off"},
	}
}

func TestApplyNginxDirectivesAddsRulesToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyNginxDirectives(tlsVhost, sampleDirectives())
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "    client_max_body_size 10M;") != 2 {
		t.Fatalf("expected one body size rule per server block, got:\n%s", got)
	}
	if strings.Count(got, "    autoindex off;") != 2 {
		t.Fatalf("expected one autoindex rule per server block, got:\n%s", got)
	}
}

func TestApplyNginxDirectivesIsIdempotent(t *testing.T) {
	once, _ := applyNginxDirectives(tlsVhost, sampleDirectives())
	twice, changed := applyNginxDirectives(once, sampleDirectives())
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyNginxDirectivesReplacesOldRules(t *testing.T) {
	first, _ := applyNginxDirectives(tlsVhost, sampleDirectives())
	second, _ := applyNginxDirectives(first, []NginxDirective{{Directive: "server_tokens", Value: "off"}})
	if strings.Contains(second, "client_max_body_size") || strings.Contains(second, "autoindex") {
		t.Fatalf("old directives are still present:\n%s", second)
	}
	if strings.Count(second, "    server_tokens off;") != 2 {
		t.Fatalf("new directive is missing:\n%s", second)
	}
}

func TestApplyNginxDirectivesRemovesRules(t *testing.T) {
	enabled, _ := applyNginxDirectives(tlsVhost, sampleDirectives())
	disabled, changed := applyNginxDirectives(enabled, nil)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, directivesStart) || strings.Contains(disabled, "client_max_body_size") {
		t.Fatalf("markers or directives still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyNginxDirectivesKeepsOtherDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    add_header X-Test "on" always;
    root /home/webuser/web/public;
}
`
	got, changed := applyNginxDirectives(config, sampleDirectives())
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, `add_header X-Test "on" always;`) {
		t.Fatalf("existing directives were removed:\n%s", got)
	}
}

func TestApplyNginxDirectivesSkipsBlocksWithoutServerName(t *testing.T) {
	config := `server {
    listen 80;
    return 404;
}
`
	got, changed := applyNginxDirectives(config, sampleDirectives())
	if changed || got != config {
		t.Fatalf("block without server_name must stay unchanged:\n%s", got)
	}
}

func TestParseNginxDirectivesValidation(t *testing.T) {
	valid, err := ParseNginxDirectives(`[{"directive":"client_max_body_size","value":"10M"}]`)
	if err != nil || len(valid) != 1 || valid[0].Value != "10M" {
		t.Fatalf("parse = %v, %v", valid, err)
	}

	invalid := []string{
		`not json`,
		`[{"directive":"add_header","value":"X-Test on"}]`,
		`[{"directive":"client_max_body_size","value":"10M; deny all"}]`,
		`[{"directive":"autoindex","value":"$var"}]`,
		`[{"directive":"server_tokens","value":"yes"}]`,
		`[{"directive":"autoindex","value":"on"},{"directive":"autoindex","value":"off"}]`,
	}
	for _, raw := range invalid {
		if _, err := ParseNginxDirectives(raw); err == nil {
			t.Fatalf("directives %s should be rejected", raw)
		}
	}
}
