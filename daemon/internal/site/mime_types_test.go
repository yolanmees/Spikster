package site

import (
	"strings"
	"testing"
)

func sampleMimeTypes() []MimeType {
	return []MimeType{
		{Extension: "wasm", Type: "application/wasm"},
		{Extension: "avif", Type: "image/avif"},
	}
}

func TestApplyMimeTypesAddsRulesToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyMimeTypes(tlsVhost, sampleMimeTypes())
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "application/wasm wasm;") != 2 {
		t.Fatalf("expected one rule per server block, got:\n%s", got)
	}
	if strings.Count(got, "image/avif avif;") != 2 {
		t.Fatalf("second mapping is missing:\n%s", got)
	}
	if strings.Count(got, "include /etc/nginx/mime.types;") != 2 {
		t.Fatalf("default mime types must stay included in both blocks:\n%s", got)
	}
	if strings.Index(got, "include /etc/nginx/mime.types;") > strings.Index(got, "types {") {
		t.Fatalf("mime.types must be included before the custom types block:\n%s", got)
	}
}

func TestApplyMimeTypesIsIdempotent(t *testing.T) {
	once, _ := applyMimeTypes(tlsVhost, sampleMimeTypes())
	twice, changed := applyMimeTypes(once, sampleMimeTypes())
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyMimeTypesReplacesOldMappings(t *testing.T) {
	first, _ := applyMimeTypes(tlsVhost, sampleMimeTypes())
	second, _ := applyMimeTypes(first, []MimeType{{Extension: "json", Type: "application/ld+json"}})
	if strings.Contains(second, "application/wasm") || strings.Contains(second, "image/avif") {
		t.Fatalf("old mappings are still present:\n%s", second)
	}
	if strings.Count(second, "application/ld+json json;") != 2 {
		t.Fatalf("new mapping is missing:\n%s", second)
	}
}

func TestApplyMimeTypesRemovesRules(t *testing.T) {
	enabled, _ := applyMimeTypes(tlsVhost, sampleMimeTypes())
	disabled, changed := applyMimeTypes(enabled, nil)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, mimeTypesStart) || strings.Contains(disabled, "application/wasm") {
		t.Fatalf("markers or mappings still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyMimeTypesKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_max_body_size 10M;
    autoindex off;
}
`
	got, changed := applyMimeTypes(config, sampleMimeTypes())
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "client_max_body_size 10M;") || !strings.Contains(got, "autoindex off;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestApplyMimeTypesSkipsBlocksWithoutServerName(t *testing.T) {
	config := `server {
    listen 80;
    return 404;
}
`
	got, changed := applyMimeTypes(config, sampleMimeTypes())
	if changed || got != config {
		t.Fatalf("block without server_name must stay unchanged:\n%s", got)
	}
}

func TestParseMimeTypesValidation(t *testing.T) {
	valid, err := ParseMimeTypes(`[{"extension":"wasm","type":"application/wasm"}]`)
	if err != nil || len(valid) != 1 || valid[0].Extension != "wasm" {
		t.Fatalf("parse = %v, %v", valid, err)
	}

	invalid := []string{
		`not json`,
		`[{"extension":"wa; sm","type":"application/wasm"}]`,
		`[{"extension":"wasm","type":"application/wasm; deny all"}]`,
		`[{"extension":"wasm","type":"$proxy_add_x_forwarded_for"}]`,
		`[{"extension":"wasm","type":"application/wasm"},{"extension":"WASM","type":"text/plain"}]`,
	}
	for _, raw := range invalid {
		if _, err := ParseMimeTypes(raw); err == nil {
			t.Fatalf("MIME types %s should be rejected", raw)
		}
	}
}

func TestParseMimeTypesRejectsTooMany(t *testing.T) {
	raw := `[`
	for i := 0; i < maxMimeTypes+1; i++ {
		if i > 0 {
			raw += ","
		}
		raw += `{"extension":"ext` + string(rune('a'+i)) + `","type":"text/plain"}`
	}
	raw += `]`
	if _, err := ParseMimeTypes(raw); err == nil {
		t.Fatal("too many MIME types should be rejected")
	}
}

func TestSetMimeTypesValidatesInput(t *testing.T) {
	if err := SetMimeTypes("bad;user", sampleMimeTypes()); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
