package site

import (
	"encoding/json"
	"strings"
	"testing"
)

func sampleRewriteRules() []RewriteRule {
	return []RewriteRule{
		{Source: "/old", Target: "/new"},
		{Source: "/shop/old", Target: "/shop/new"},
	}
}

func TestApplyRewriteRulesAddsRuleToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyRewriteRules(tlsVhost, sampleRewriteRules())
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "rewrite ^/old$ /new? last;") != 2 {
		t.Fatalf("expected one rule per server block, got:\n%s", got)
	}
	if strings.Count(got, "rewrite ^/shop/old$ /shop/new? last;") != 2 {
		t.Fatalf("expected second rule per server block, got:\n%s", got)
	}
}

func TestApplyRewriteRulesIsIdempotent(t *testing.T) {
	once, _ := applyRewriteRules(tlsVhost, sampleRewriteRules())
	twice, changed := applyRewriteRules(once, sampleRewriteRules())
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyRewriteRulesReplacesOldRules(t *testing.T) {
	first, _ := applyRewriteRules(tlsVhost, sampleRewriteRules())
	second, _ := applyRewriteRules(first, []RewriteRule{{Source: "/other", Target: "/home"}})
	if strings.Contains(second, "rewrite ^/old$") {
		t.Fatalf("old rule is still present:\n%s", second)
	}
	if strings.Count(second, "rewrite ^/other$ /home? last;") != 2 {
		t.Fatalf("new rule is missing:\n%s", second)
	}
}

func TestApplyRewriteRulesRemovesRules(t *testing.T) {
	enabled, _ := applyRewriteRules(tlsVhost, sampleRewriteRules())
	disabled, changed := applyRewriteRules(enabled, nil)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, rewriteRulesStart) || strings.Contains(disabled, "rewrite ^/old$") {
		t.Fatalf("rewrite markers or rules still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyRewriteRulesKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_max_body_size 10M;
    autoindex off;
}
`
	got, changed := applyRewriteRules(config, sampleRewriteRules())
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "client_max_body_size 10M;") || !strings.Contains(got, "autoindex off;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestParseRewriteRulesValidatesPaths(t *testing.T) {
	valid := `[{"source":"/old","target":"/new"}]`
	if _, err := ParseRewriteRules(valid); err != nil {
		t.Fatalf("valid rules rejected: %v", err)
	}

	unsafe := []string{
		`[{"source":"/old; deny all;","target":"/new"}]`,
		`[{"source":"old","target":"/new"}]`,
		`[{"source":"/old","target":"$uri"}]`,
		`[{"source":"/old","target":"/old"}]`,
		`[{"source":"/old","target":"/new"},{"source":"/OLD","target":"/new"}]`,
	}
	for _, raw := range unsafe {
		if _, err := ParseRewriteRules(raw); err == nil {
			t.Fatalf("unsafe rules accepted: %s", raw)
		}
	}
}

func TestParseRewriteRulesRejectsTooManyRules(t *testing.T) {
	rules := make([]RewriteRule, maxRewriteRules+1)
	for i := range rules {
		rules[i] = RewriteRule{Source: "/old" + string(rune('a'+i)), Target: "/new"}
	}
	data, err := json.Marshal(rules)
	if err != nil {
		t.Fatal(err)
	}
	if _, err := ParseRewriteRules(string(data)); err == nil {
		t.Fatal("too many rules accepted")
	}
}
