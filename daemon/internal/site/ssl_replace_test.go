package site

import (
	"strings"
	"testing"
)

func TestSslCertbotArgsAddsForceRenewalOnlyForReplace(t *testing.T) {
	regular := sslCertbotArgs("example.com", false)
	if strings.Contains(strings.Join(regular, " "), "--force-renewal") {
		t.Fatalf("regular issue must not force renewal: %v", regular)
	}

	replace := sslCertbotArgs("example.com", true)
	if !containsArg(replace, "--force-renewal") {
		t.Fatalf("replace must force renewal: %v", replace)
	}
	if !containsArg(replace, "example.com") || !containsArg(replace, "--nginx") {
		t.Fatalf("replace must keep the normal certbot options: %v", replace)
	}
}

func TestReplaceSSLValidatesInputBeforeSideEffects(t *testing.T) {
	if err := ReplaceSSL("bad;user", "example.com"); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := ReplaceSSL("webuser", "bad;domain"); err == nil || !strings.Contains(err.Error(), "invalid domain") {
		t.Fatalf("error = %v, want invalid domain", err)
	}
}

func containsArg(args []string, want string) bool {
	for _, arg := range args {
		if arg == want {
			return true
		}
	}
	return false
}
