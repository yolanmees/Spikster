package site

import (
	"strings"
	"testing"
)

func TestApplyDirectoryListingAddsRuleToHttpAndTlsBlocks(t *testing.T) {
	got, changed := applyDirectoryListing(tlsVhost, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, listingRule) != 2 {
		t.Fatalf("expected one rule per server block, got:\n%s", got)
	}
}

func TestApplyDirectoryListingIsIdempotent(t *testing.T) {
	once, _ := applyDirectoryListing(tlsVhost, true)
	twice, changed := applyDirectoryListing(once, true)
	if changed {
		t.Fatal("second enable should not change the config")
	}
	if twice != once {
		t.Fatalf("config changed on second enable:\n%s", twice)
	}
}

func TestApplyDirectoryListingRemovesRule(t *testing.T) {
	enabled, _ := applyDirectoryListing(tlsVhost, true)
	disabled, changed := applyDirectoryListing(enabled, false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, listingRule) || strings.Contains(disabled, listingStart) {
		t.Fatalf("directory listing markers still present:\n%s", disabled)
	}
	if disabled != tlsVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyDirectoryListingKeepsCustomDirectives(t *testing.T) {
	config := `server {
    listen 80;
    server_name example.com;
    client_max_body_size 10M;
    autoindex off;
}
`
	got, changed := applyDirectoryListing(config, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "client_max_body_size 10M;") || !strings.Contains(got, "autoindex off;") {
		t.Fatalf("custom directives were removed:\n%s", got)
	}
}

func TestApplyDirectoryListingSkipsBlocksWithoutServerName(t *testing.T) {
	config := `server {
    listen 80;
    return 404;
}
`
	got, changed := applyDirectoryListing(config, true)
	if changed || got != config {
		t.Fatalf("block without server_name must stay unchanged:\n%s", got)
	}
}

func TestSetDirectoryListingValidatesUsername(t *testing.T) {
	err := SetDirectoryListing("bad;user", true)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
