package site

import (
	"strings"
	"testing"
)

func sampleHeaders() []HttpHeader {
	return []HttpHeader{
		{Name: "X-Frame-Options", Value: "SAMEORIGIN"},
		{Name: "Referrer-Policy", Value: "no-referrer"},
	}
}

func TestApplyHttpHeadersAddsRulesToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyHttpHeaders(tlsVhost, sampleHeaders())
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, `add_header X-Frame-Options "SAMEORIGIN" always;`) != 2 {
		t.Fatalf("expected one rule per server block, got:\n%s", got)
	}
	if strings.Count(got, `add_header Referrer-Policy "no-referrer" always;`) != 2 {
		t.Fatalf("second header is missing:\n%s", got)
	}
}

func TestApplyHttpHeadersIsIdempotent(t *testing.T) {
	once, _ := applyHttpHeaders(tlsVhost, sampleHeaders())
	twice, changed := applyHttpHeaders(once, sampleHeaders())
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyHttpHeadersReplacesOldHeaders(t *testing.T) {
	first, _ := applyHttpHeaders(tlsVhost, sampleHeaders())
	second, _ := applyHttpHeaders(first, []HttpHeader{{Name: "X-Content-Type-Options", Value: "nosniff"}})
	if strings.Contains(second, "X-Frame-Options") || strings.Contains(second, "Referrer-Policy") {
		t.Fatalf("old headers are still present:\n%s", second)
	}
	if strings.Count(second, `add_header X-Content-Type-Options "nosniff" always;`) != 2 {
		t.Fatalf("new header is missing:\n%s", second)
	}
}

func TestApplyHttpHeadersRemovesRules(t *testing.T) {
	enabled, _ := applyHttpHeaders(tlsVhost, sampleHeaders())
	disabled, changed := applyHttpHeaders(enabled, nil)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, headersStart) || strings.Contains(disabled, "X-Frame-Options") {
		t.Fatalf("markers or headers still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyHttpHeadersKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_max_body_size 10M;
    autoindex off;
}
`
	got, changed := applyHttpHeaders(config, sampleHeaders())
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "client_max_body_size 10M;") || !strings.Contains(got, "autoindex off;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestApplyHttpHeadersSkipsBlocksWithoutServerName(t *testing.T) {
	config := `server {
    listen 80;
    return 404;
}
`
	got, changed := applyHttpHeaders(config, sampleHeaders())
	if changed || got != config {
		t.Fatalf("block without server_name must stay unchanged:\n%s", got)
	}
}

func TestParseHttpHeadersValidation(t *testing.T) {
	valid, err := ParseHttpHeaders(`[{"name":"X-Frame-Options","value":"SAMEORIGIN"}]`)
	if err != nil || len(valid) != 1 || valid[0].Name != "X-Frame-Options" {
		t.Fatalf("parse = %v, %v", valid, err)
	}

	invalid := []string{
		`not json`,
		`[{"name":"X; deny all","value":"SAMEORIGIN"}]`,
		`[{"name":"X-Test","value":"foo\nbar"}]`,
		`[{"name":"X-Test","value":"$proxy_add_x_forwarded_for"}]`,
		`[{"name":"Strict-Transport-Security","value":"max-age=1"}]`,
		`[{"name":"X-Test","value":"a"},{"name":"x-test","value":"b"}]`,
	}
	for _, raw := range invalid {
		if _, err := ParseHttpHeaders(raw); err == nil {
			t.Fatalf("headers %s should be rejected", raw)
		}
	}
}

func TestParseHttpHeadersRejectsTooMany(t *testing.T) {
	raw := `[`
	for i := 0; i < maxHeaders+1; i++ {
		if i > 0 {
			raw += ","
		}
		raw += `{"name":"X-Test-` + string(rune('A'+i%26)) + `","value":"on"}`
	}
	raw += `]`
	if _, err := ParseHttpHeaders(raw); err == nil {
		t.Fatal("too many headers should be rejected")
	}
}

func TestSetHttpHeadersValidatesInput(t *testing.T) {
	if err := SetHttpHeaders("bad;user", sampleHeaders()); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
