package site

import (
	"strings"
	"testing"
)

func TestPreviewVhostUsesDedicatedPort(t *testing.T) {
	s := Site{Username: "webuser", PHP: "8.4", Basepath: "public"}
	got := previewVhost(s, 8123)

	for _, want := range []string{
		"listen 8123;",
		"listen [::]:8123;",
		"server_name _;",
		"root /home/webuser/web/public;",
		"fastcgi_pass unix:/var/run/php/php8.4-fpm-webuser.sock;",
		"include /etc/nginx/spikster/webuser.conf;",
	} {
		if !strings.Contains(got, want) {
			t.Fatalf("preview vhost missing %q:\n%s", want, got)
		}
	}
	if strings.Contains(got, "443 ssl") {
		t.Fatalf("preview must stay http only:\n%s", got)
	}
}

func TestPreviewVhostUsesDefaultWebRoot(t *testing.T) {
	got := previewVhost(Site{Username: "webuser", PHP: "8.3"}, 8101)
	if !strings.Contains(got, "root /home/webuser/web;") {
		t.Fatalf("expected default web root:\n%s", got)
	}
}

func TestValidatePreviewPort(t *testing.T) {
	if err := validatePreviewPort(8100); err != nil {
		t.Fatalf("8100 should be valid, got %v", err)
	}
	if err := validatePreviewPort(65535); err != nil {
		t.Fatalf("65535 should be valid, got %v", err)
	}
	for _, port := range []int{-1, 0, 80, 8099, 65536} {
		if err := validatePreviewPort(port); err == nil {
			t.Fatalf("port %d should be rejected", port)
		}
	}
}

func TestSetPreviewRejectsInjectedPhpVersion(t *testing.T) {
	s := Site{Username: "webuser", PHP: "8.4; include /etc/passwd;", Basepath: "public"}
	if err := SetPreview(s, 8123); err == nil || !strings.Contains(err.Error(), "invalid php version") {
		t.Fatalf("error = %v, want invalid php version", err)
	}
}

func TestSetPreviewRejectsBadPort(t *testing.T) {
	s := Site{Username: "webuser", PHP: "8.4"}
	if err := SetPreview(s, 80); err == nil || !strings.Contains(err.Error(), "invalid preview port") {
		t.Fatalf("error = %v, want invalid preview port", err)
	}
}

func TestPreviewPathsAreSeparateFromSiteVhost(t *testing.T) {
	available, enabled := previewPaths("webuser")
	if !strings.HasSuffix(available, "spikster-preview-webuser.conf") ||
		!strings.HasSuffix(enabled, "spikster-preview-webuser.conf") {
		t.Fatalf("unexpected preview paths: %s %s", available, enabled)
	}
}
