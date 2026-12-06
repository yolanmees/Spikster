package server

import (
	"encoding/json"
	"strings"
	"testing"
)

const aptUpgradableTable = `Listing... Done
openssl/jammy-updates,jammy-security 3.0.2-0ubuntu1.19 amd64 [upgradable from: 3.0.2-0ubuntu1.18]
curl/jammy-updates 7.81.0-1ubuntu1.16 amd64 [upgradable from: 7.81.0-1ubuntu1.15]
vim/jammy 2:8.2.3995-1ubuntu2.15 amd64 [upgradable from: 2:8.2.3995-1ubuntu2.14]
broken row
bad;name/jammy-security 1.0 amd64
`

func TestParseAptUpgradable(t *testing.T) {
	updates := parseAptUpgradable(aptUpgradableTable)
	if len(updates) != 3 {
		t.Fatalf("parseAptUpgradable() returned %d updates, want 3", len(updates))
	}

	openssl := updates[0]
	if openssl.Package != "openssl" || openssl.Version != "3.0.2-0ubuntu1.19" ||
		openssl.Origin != "jammy-updates,jammy-security" || !openssl.Security {
		t.Errorf("first update = %+v, want a security update for openssl", openssl)
	}

	curl := updates[1]
	if curl.Package != "curl" || curl.Security {
		t.Errorf("second update = %+v, want a normal update for curl", curl)
	}

	vim := updates[2]
	if vim.Package != "vim" || vim.Version != "2:8.2.3995-1ubuntu2.15" {
		t.Errorf("third update = %+v, want vim with a version containing a colon", vim)
	}
}

func TestSecurityUpdatesJSON(t *testing.T) {
	updates := parseAptUpgradable(aptUpgradableTable)
	securityCount := 0
	for _, update := range updates {
		if update.Security {
			securityCount++
		}
	}

	data, err := json.Marshal(SecurityUpdateList{Updates: updates, Total: len(updates), SecurityCount: securityCount})
	if err != nil {
		t.Fatalf("marshal security updates: %v", err)
	}

	var payload SecurityUpdateList
	if err := json.Unmarshal(data, &payload); err != nil {
		t.Fatalf("unmarshal security updates: %v", err)
	}
	if payload.Total != 3 || payload.SecurityCount != 1 || len(payload.Updates) != 3 {
		t.Fatalf("payload has total %d, %d security and %d updates, want 3, 1 and 3", payload.Total, payload.SecurityCount, len(payload.Updates))
	}
	if !strings.Contains(string(data), `"package":"openssl"`) || !strings.Contains(string(data), `"security_count":1`) {
		t.Errorf("payload misses the expected fields: %s", data)
	}
}
