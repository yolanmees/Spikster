package site

import (
	"bytes"
	"strings"
	"testing"
	"text/template"
)

func TestValidateAliasDomainAcceptsOneLeftmostWildcard(t *testing.T) {
	for _, domain := range []string{"*.example.com", "*.a.example.com", "www.example.com"} {
		if err := validateAliasDomain(domain); err != nil {
			t.Errorf("validateAliasDomain(%q) error = %v, want nil", domain, err)
		}
	}
}

func TestValidateAliasDomainRejectsUnsafeWildcards(t *testing.T) {
	for _, domain := range []string{"", "*.com", "*.*.example.com", "www.*.example.com", "*.example.com; deny all;", "bad;domain"} {
		if err := validateAliasDomain(domain); err == nil || !strings.Contains(err.Error(), "invalid domain") {
			t.Errorf("validateAliasDomain(%q) error = %v, want invalid domain", domain, err)
		}
	}
}

func TestAliasConfigNameKeepsWildcardOutOfFileName(t *testing.T) {
	tests := map[string]string{
		"*.example.com":   "wildcard_example_com",
		"*.a.example.com": "wildcard_a_example_com",
		"www.example.com": "www.example.com",
	}
	for domain, want := range tests {
		if got := aliasConfigName(domain); got != want {
			t.Errorf("aliasConfigName(%q) = %q, want %q", domain, got, want)
		}
	}
}

func TestAliasTemplateRendersWildcardVhost(t *testing.T) {
	a := Alias{
		Domain:             "*.example.com",
		Username:           "webuser",
		PHP:                "8.4",
		UploadLimitLine:    UploadLimitLine(""),
		RequestTimeoutLine: RequestTimeoutLine(0),
	}

	tmpl, err := template.New("alias").Parse(aliasTpl)
	if err != nil {
		t.Fatalf("parse alias template: %v", err)
	}
	var out bytes.Buffer
	if err := tmpl.Execute(&out, a); err != nil {
		t.Fatalf("render alias template: %v", err)
	}
	if !strings.Contains(out.String(), "server_name *.example.com;") {
		t.Fatalf("rendered vhost has no wildcard server_name: %s", out.String())
	}
	if !strings.Contains(out.String(), "client_max_body_size 256M;") {
		t.Fatalf("rendered vhost has no default upload limit: %s", out.String())
	}
}

func TestEnableAliasSSLRejectsWildcard(t *testing.T) {
	err := EnableAliasSSL("*.example.com")
	if err == nil || !strings.Contains(err.Error(), "DNS validation") {
		t.Fatalf("EnableAliasSSL wildcard error = %v, want DNS validation", err)
	}
}
