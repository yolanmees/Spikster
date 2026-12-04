package site

import (
	"strings"
	"testing"
)

func TestSslRevokeArgsUseCertbotRevoke(t *testing.T) {
	args := sslRevokeArgs("example.com")
	for _, want := range []string{"certbot", "revoke", "--cert-name", "example.com", "--non-interactive", "--reason", "unspecified"} {
		if !containsArg(args, want) {
			t.Fatalf("revoke args missing %q: %v", want, args)
		}
	}
	if strings.Contains(strings.Join(args, " "), "--delete") {
		t.Fatalf("revoke must keep the cert so it can be replaced: %v", args)
	}
}

func TestRevokeSSLValidatesInputBeforeSideEffects(t *testing.T) {
	if err := RevokeSSL("bad;user", "example.com"); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := RevokeSSL("webuser", "bad;domain"); err == nil || !strings.Contains(err.Error(), "invalid domain") {
		t.Fatalf("error = %v, want invalid domain", err)
	}
}
