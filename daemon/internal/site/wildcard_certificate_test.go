package site

import (
	"errors"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestWildcardCertbotArgsUseDnsCloudflareWithoutTokenInArgs(t *testing.T) {
	token := "abcdefghijklmnopqrstuvwxyz0123456789"
	args := wildcardCertbotArgs("example.com", "/etc/spikster/certbot-cloudflare.ini")
	joined := strings.Join(args, " ")
	if strings.Contains(joined, token) {
		t.Fatalf("token must not appear in command arguments: %s", joined)
	}
	for _, want := range []string{"certonly", "--dns-cloudflare", "-d", "example.com", "*.example.com", "--non-interactive"} {
		if !containsArg(args, want) {
			t.Errorf("missing %q in %v", want, args)
		}
	}
}

func TestValidateCloudflareToken(t *testing.T) {
	for _, token := range []string{"", "short", "bad token with spaces", "quoted\n[section]", strings.Repeat("a", 201)} {
		if err := validateCloudflareToken(token); err == nil {
			t.Errorf("validateCloudflareToken(%q) = nil, want error", token)
		}
	}
	if err := validateCloudflareToken("abcdefghijklmnopqrstuvwxyz0123456789"); err != nil {
		t.Fatalf("valid token rejected: %v", err)
	}
}

func TestWildcardCertConfigReplacesItsOwnBlock(t *testing.T) {
	base := "server {\n    listen 80;\n    server_name example.com;\n}\n"
	updated, changed, err := wildcardCertConfig(base, "example.com", "/etc/letsencrypt/live/example.com")
	if err != nil || !changed {
		t.Fatalf("wildcardCertConfig: changed=%v err=%v", changed, err)
	}
	for _, want := range []string{"server_name example.com *.example.com;", "ssl_certificate /etc/letsencrypt/live/example.com/fullchain.pem;"} {
		if !strings.Contains(updated, want) {
			t.Errorf("missing %q in:\n%s", want, updated)
		}
	}
	if strings.Contains(updated, "listen 80;") == false {
		t.Error("plain HTTP block must stay in the config")
	}
	stale := strings.Replace(updated, "ssl_certificate ", "old directive ", 1)
	again, changed, err := wildcardCertConfig(stale, "example.com", "/etc/letsencrypt/live/example.com")
	if err != nil || !changed || strings.Contains(again, "old directive") {
		t.Fatalf("old marked block was not replaced: changed=%v err=%v\n%s", changed, err, again)
	}
	stable, changed, err := wildcardCertConfig(again, "example.com", "/etc/letsencrypt/live/example.com")
	if err != nil || changed || stable != again {
		t.Fatalf("second call must be stable: changed=%v err=%v", changed, err)
	}
}

func TestEnableWildcardSSLValidatesBeforeRunningAnything(t *testing.T) {
	oldRun, oldTest := wildcardCertRun, wildcardCertTest
	defer func() { wildcardCertRun, wildcardCertTest = oldRun, oldTest }()
	called := false
	wildcardCertRun = func(args ...string) error { called = true; return nil }
	wildcardCertTest = func(conf string) error { return nil }

	token := "abcdefghijklmnopqrstuvwxyz0123456789"
	for _, tc := range []struct{ username, domain, token string }{
		{"bad;user", "example.com", token},
		{"webuser", "bad;domain", token},
		{"webuser", "example.com", "short"},
	} {
		if err := EnableWildcardSSL(tc.username, tc.domain, tc.token); err == nil {
			t.Errorf("EnableWildcardSSL(%q, %q) = nil, want error", tc.username, tc.domain)
		}
	}
	if called {
		t.Fatal("certbot must not run when input is invalid")
	}
}

func TestEnableWildcardSSLRollsBackConfigOnFailedNginxTest(t *testing.T) {
	base := t.TempDir()
	oldDir, oldAvailable, oldRun, oldTest := wildcardCertDir, wildcardCertAvailable, wildcardCertRun, wildcardCertTest
	oldReload := wildcardCertReload
	defer func() {
		wildcardCertDir, wildcardCertAvailable, wildcardCertRun, wildcardCertTest, wildcardCertReload = oldDir, oldAvailable, oldRun, oldTest, oldReload
	}()
	available := filepath.Join(base, "sites-available")
	if err := os.MkdirAll(available, 0755); err != nil {
		t.Fatalf("make dirs: %v", err)
	}
	wildcardCertDir = base
	wildcardCertAvailable = available
	wildcardCertRun = func(args ...string) error { return nil }
	wildcardCertTest = func(conf string) error { return errors.New("nginx -t failed") }
	wildcardCertReload = func() error { return nil }

	conf := filepath.Join(available, "webuser.conf")
	original := "server {\n    listen 80;\n    server_name example.com;\n}\n"
	if err := os.WriteFile(conf, []byte(original), 0644); err != nil {
		t.Fatalf("write config: %v", err)
	}

	err := EnableWildcardSSL("webuser", "example.com", "abcdefghijklmnopqrstuvwxyz0123456789")
	if err == nil || !strings.Contains(err.Error(), "nginx config test failed") {
		t.Fatalf("error = %v, want nginx config test failed", err)
	}
	after, err := os.ReadFile(conf)
	if err != nil {
		t.Fatalf("read config: %v", err)
	}
	if string(after) != original {
		t.Fatalf("config was not restored:\n%s", after)
	}
}
