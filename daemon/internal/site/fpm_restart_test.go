package site

import (
	"strings"
	"testing"
)

func TestReloadSitePHPRejectsBadUsername(t *testing.T) {
	err := ReloadSitePHP("webuser; rm -rf /", "8.4")
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Errorf("ReloadSitePHP bad username error = %v, want invalid username", err)
	}
}

func TestReloadSitePHPRejectsBadVersion(t *testing.T) {
	err := ReloadSitePHP("webuser", "8.4; rm -rf /")
	if err == nil || !strings.Contains(err.Error(), "invalid PHP version") {
		t.Errorf("ReloadSitePHP bad version error = %v, want invalid PHP version", err)
	}
}

func TestReloadSitePHPRequiresPoolFile(t *testing.T) {
	err := ReloadSitePHP("zzspiksternopool", "8.4")
	if err == nil || !strings.Contains(err.Error(), "php pool not found") {
		t.Errorf("ReloadSitePHP missing pool error = %v, want php pool not found", err)
	}
}
