package site

import (
	"encoding/json"
	"strings"
	"testing"
)

const wafSampleConfig = `server {
    listen 80;
    server_name example.com;
    root /var/www/example;
}

server {
    listen 443 ssl;
    server_name example.com;
    root /var/www/example;
}
`

func TestParseWafIpsNormalizesEntries(t *testing.T) {
	ips, err := ParseWafIps(`[" 203.0.113.7 ", "203.0.113.7", "10.0.0.9/8", "2001:db8::1"]`)
	if err != nil {
		t.Fatalf("ParseWafIps error = %v", err)
	}
	want := []string{"203.0.113.7", "10.0.0.0/8", "2001:db8::1"}
	if len(ips) != len(want) {
		t.Fatalf("ParseWafIps = %v, want %v", ips, want)
	}
	for i := range want {
		if ips[i] != want[i] {
			t.Fatalf("ParseWafIps[%d] = %s, want %s", i, ips[i], want[i])
		}
	}
}

func TestParseWafIpsRejectsUnsafeValues(t *testing.T) {
	for _, raw := range []string{
		`not json`,
		`["203.0.113.7; deny all;"]`,
		`["999.0.0.1"]`,
		`["10.0.0.0/33"]`,
		`[1]`,
	} {
		if _, err := ParseWafIps(raw); err == nil {
			t.Errorf("ParseWafIps(%s) error = nil, want error", raw)
		}
	}
}

func TestParseWafIpsRejectsLongList(t *testing.T) {
	raw := make([]string, wafMaxEntries+1)
	for i := range raw {
		raw[i] = "203.0.113.1"
	}
	data, _ := json.Marshal(raw)
	if _, err := ParseWafIps(string(data)); err == nil {
		t.Fatal("ParseWafIps error = nil, want too many entries")
	}
}

func TestApplyWafFilterAddsRulesToEveryServerBlock(t *testing.T) {
	updated, changed := applyWafFilter(wafSampleConfig, []string{"203.0.113.7", "10.0.0.0/8"})
	if !changed {
		t.Fatal("applyWafFilter changed = false, want true")
	}
	if strings.Count(updated, "deny 203.0.113.7;") != 2 {
		t.Fatalf("expected deny rule in both server blocks, got:\n%s", updated)
	}
	if strings.Count(updated, wafStart) != 2 || strings.Count(updated, wafEnd) != 2 {
		t.Fatalf("expected two marked blocks, got:\n%s", updated)
	}
	if !strings.Contains(updated, "root /var/www/example;") {
		t.Fatalf("applyWafFilter removed other directives:\n%s", updated)
	}
}

func TestApplyWafFilterIsIdempotent(t *testing.T) {
	once, _ := applyWafFilter(wafSampleConfig, []string{"203.0.113.7"})
	twice, changed := applyWafFilter(once, []string{"203.0.113.7"})
	if changed || once != twice {
		t.Fatalf("applyWafFilter is not idempotent:\n%s", twice)
	}
}

func TestApplyWafFilterReplacesOldRules(t *testing.T) {
	once, _ := applyWafFilter(wafSampleConfig, []string{"203.0.113.7"})
	updated, _ := applyWafFilter(once, []string{"198.51.100.2"})
	if strings.Contains(updated, "203.0.113.7") || !strings.Contains(updated, "deny 198.51.100.2;") {
		t.Fatalf("applyWafFilter did not replace rules:\n%s", updated)
	}
}

func TestApplyWafFilterRemovesRules(t *testing.T) {
	once, _ := applyWafFilter(wafSampleConfig, []string{"203.0.113.7"})
	updated, changed := applyWafFilter(once, nil)
	if !changed || strings.Contains(updated, wafStart) || strings.Contains(updated, "deny ") {
		t.Fatalf("applyWafFilter did not remove rules:\n%s", updated)
	}
}

func TestApplyWafFilterKeepsConfigWithoutServerName(t *testing.T) {
	config := "server {\n    listen 80;\n}\n"
	updated, changed := applyWafFilter(config, []string{"203.0.113.7"})
	if changed || updated != config {
		t.Fatalf("applyWafFilter changed a config without server_name:\n%s", updated)
	}
}
