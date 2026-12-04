package site

import (
	"strings"
	"testing"
)

func TestCompressionBlockUsesFixedNginxLines(t *testing.T) {
	gzip := strings.Join(compressionBlock("gzip", false), "\n")
	if !strings.Contains(gzip, "    gzip on;") || strings.Contains(gzip, "brotli on;") {
		t.Fatalf("gzip block is wrong:\n%s", gzip)
	}

	both := strings.Join(compressionBlock("gzip+brotli", true), "\n")
	if !strings.Contains(both, "    brotli on;") || !strings.Contains(both, "expires 30d;") {
		t.Fatalf("brotli cache block is wrong:\n%s", both)
	}

	off := strings.Join(compressionBlock("off", false), "\n")
	if strings.Contains(off, "gzip on;") || strings.Contains(off, "expires") {
		t.Fatalf("off block must be empty:\n%s", off)
	}
}

func TestApplyCompressionAddsRulesToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyCompression(tlsVhost, "gzip", true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "    gzip on;") != 2 {
		t.Fatalf("expected one gzip rule per server block, got:\n%s", got)
	}
	if strings.Count(got, "        expires 30d;") != 2 {
		t.Fatalf("expected one cache rule per server block, got:\n%s", got)
	}
}

func TestApplyCompressionIsIdempotent(t *testing.T) {
	once, _ := applyCompression(tlsVhost, "gzip+brotli", true)
	twice, changed := applyCompression(once, "gzip+brotli", true)
	if changed || twice != once {
		t.Fatalf("second save should not change the config:\n%s", twice)
	}
}

func TestApplyCompressionReplacesOldSettings(t *testing.T) {
	first, _ := applyCompression(tlsVhost, "gzip+brotli", true)
	second, _ := applyCompression(first, "gzip", false)
	if strings.Contains(second, "brotli") || strings.Contains(second, "expires") {
		t.Fatalf("old settings are still present:\n%s", second)
	}
	if !strings.Contains(second, "    gzip on;") {
		t.Fatalf("new settings are missing:\n%s", second)
	}
}

func TestApplyCompressionRemovesRules(t *testing.T) {
	enabled, _ := applyCompression(tlsVhost, "gzip", true)
	disabled, changed := applyCompression(enabled, "off", false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, compressionStart) || strings.Contains(disabled, "gzip on;") {
		t.Fatalf("markers or rules still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyCompressionKeepsOtherDirectives(t *testing.T) {
	got, changed := applyCompression(tlsVhost, "gzip", false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "listen 443 ssl http2; # managed by Certbot") {
		t.Fatalf("existing directives were removed:\n%s", got)
	}
}

func TestParseCompressionModeRejectsInjection(t *testing.T) {
	for _, raw := range []string{"", "gzip; rm -rf /", "GZIP", "off\nlocation / {}"} {
		if _, err := ParseCompressionMode(raw); err == nil {
			t.Errorf("ParseCompressionMode(%q) should fail", raw)
		}
	}
	for _, raw := range []string{"off", "gzip", "gzip+brotli"} {
		if _, err := ParseCompressionMode(raw); err != nil {
			t.Errorf("ParseCompressionMode(%q) failed: %v", raw, err)
		}
	}
}
