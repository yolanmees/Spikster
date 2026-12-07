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

func TestWildcardRenewArgsUseSavedCertbotConfig(t *testing.T) {
	args := wildcardRenewArgs("example.com")
	for _, want := range []string{"certbot", "renew", "--cert-name", "example.com", "--non-interactive"} {
		if !containsArg(args, want) {
			t.Errorf("missing %q in %v", want, args)
		}
	}
	joined := strings.Join(args, " ")
	if strings.Contains(joined, "credentials") || strings.Contains(joined, "token") {
		t.Fatalf("renew must use the saved config, not new credentials: %s", joined)
	}
}

func TestWriteWildcardRenewHookIsExecutableAndIdempotent(t *testing.T) {
	old := wildcardHookDir
	defer func() { wildcardHookDir = old }()
	wildcardHookDir = filepath.Join(t.TempDir(), "deploy")

	for i := 0; i < 2; i++ {
		if err := writeWildcardRenewHook(); err != nil {
			t.Fatalf("writeWildcardRenewHook: %v", err)
		}
	}
	path := filepath.Join(wildcardHookDir, "spikster-wildcard")
	data, err := os.ReadFile(path)
	if err != nil {
		t.Fatalf("read hook: %v", err)
	}
	if string(data) != wildcardHookContent {
		t.Fatalf("hook content = %q, want %q", data, wildcardHookContent)
	}
	if !strings.Contains(string(data), "nginx -s reload") {
		t.Fatal("hook must reload nginx so renewed certificates are served")
	}
	info, err := os.Stat(path)
	if err != nil {
		t.Fatalf("stat hook: %v", err)
	}
	if info.Mode().Perm() != 0755 {
		t.Fatalf("hook mode = %v, want 0755", info.Mode().Perm())
	}
}

func TestRenewWildcardSSLValidatesBeforeRunningAnything(t *testing.T) {
	oldRun, oldReload := wildcardCertRun, wildcardCertReload
	defer func() { wildcardCertRun, wildcardCertReload = oldRun, oldReload }()
	called := false
	wildcardCertRun = func(args ...string) error { called = true; return nil }
	wildcardCertReload = func() error { return nil }

	for _, domain := range []string{"bad;domain", "*.example.com", "", "../etc/passwd"} {
		if err := RenewWildcardSSL(domain); err == nil {
			t.Errorf("RenewWildcardSSL(%q) = nil, want error", domain)
		}
	}
	if called {
		t.Fatal("certbot must not run when the domain is invalid")
	}
}

func TestRenewWildcardSSLInstallsHookAndRenews(t *testing.T) {
	oldDir, oldRun, oldReload := wildcardHookDir, wildcardCertRun, wildcardCertReload
	defer func() {
		wildcardHookDir, wildcardCertRun, wildcardCertReload = oldDir, oldRun, oldReload
	}()
	wildcardHookDir = filepath.Join(t.TempDir(), "deploy")
	var got []string
	wildcardCertRun = func(args ...string) error { got = args; return nil }
	reloaded := false
	wildcardCertReload = func() error { reloaded = true; return nil }

	if err := RenewWildcardSSL("example.com"); err != nil {
		t.Fatalf("RenewWildcardSSL: %v", err)
	}
	if !containsArg(got, "renew") || !containsArg(got, "--cert-name") {
		t.Fatalf("expected a certbot renew call, got %v", got)
	}
	if !reloaded {
		t.Fatal("nginx must be reloaded after renewal")
	}
	if _, err := os.Stat(filepath.Join(wildcardHookDir, "spikster-wildcard")); err != nil {
		t.Fatalf("renew did not install the deploy hook: %v", err)
	}
}

func TestRenewWildcardSSLReturnsCertbotError(t *testing.T) {
	oldDir, oldRun, oldReload := wildcardHookDir, wildcardCertRun, wildcardCertReload
	defer func() {
		wildcardHookDir, wildcardCertRun, wildcardCertReload = oldDir, oldRun, oldReload
	}()
	wildcardHookDir = filepath.Join(t.TempDir(), "deploy")
	wildcardCertRun = func(args ...string) error { return errors.New("certbot failed") }
	wildcardCertReload = func() error { return nil }

	err := RenewWildcardSSL("example.com")
	if err == nil || !strings.Contains(err.Error(), "certbot renew") {
		t.Fatalf("error = %v, want certbot renew failure", err)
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
	oldDir, oldAvailable, oldHook, oldRun, oldTest := wildcardCertDir, wildcardCertAvailable, wildcardHookDir, wildcardCertRun, wildcardCertTest
	oldReload := wildcardCertReload
	defer func() {
		wildcardCertDir, wildcardCertAvailable, wildcardHookDir, wildcardCertRun, wildcardCertTest, wildcardCertReload = oldDir, oldAvailable, oldHook, oldRun, oldTest, oldReload
	}()
	available := filepath.Join(base, "sites-available")
	if err := os.MkdirAll(available, 0755); err != nil {
		t.Fatalf("make dirs: %v", err)
	}
	wildcardCertDir = base
	wildcardCertAvailable = available
	wildcardHookDir = filepath.Join(base, "hooks")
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
	if _, err := os.Stat(filepath.Join(wildcardHookDir, "spikster-wildcard")); err != nil {
		t.Fatalf("issuance did not install the deploy hook: %v", err)
	}
}
