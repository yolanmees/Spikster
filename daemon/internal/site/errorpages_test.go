package site

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

const errorPagesVhost = `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
}
`

func TestApplyErrorPagesAddsDirectivesToServerBlock(t *testing.T) {
	pages := map[string]string{"404": "<h1>Missing</h1>", "503": "<h1>Back soon</h1>"}
	got, changed := applyErrorPages(errorPagesVhost, "webuser", pages)
	if !changed {
		t.Fatal("expected config to change")
	}
	for _, want := range []string{
		errorPagesStart,
		errorPagesEnd,
		"fastcgi_intercept_errors on;",
		"error_page 404 /__spikster_error/404.html;",
		"error_page 503 /__spikster_error/503.html;",
		"location = /__spikster_error/404.html {",
		"internal;",
		"alias /home/webuser/.spikster/errors/404.html;",
	} {
		if !strings.Contains(got, want) {
			t.Fatalf("missing %q in config:\n%s", want, got)
		}
	}
	if strings.Contains(got, "error_page 500") {
		t.Fatalf("unconfigured status was added:\n%s", got)
	}
	if strings.Index(got, "server_name example.com;") > strings.Index(got, errorPagesStart) ||
		strings.Index(got, errorPagesEnd) > strings.LastIndex(got, "}") {
		t.Fatalf("error page block must stay inside the server block:\n%s", got)
	}
}

func TestApplyErrorPagesAddsNewStatuses(t *testing.T) {
	pages := map[string]string{
		"403": "<h1>Forbidden</h1>",
		"502": "<h1>Bad gateway</h1>",
		"504": "<h1>Timeout</h1>",
	}
	got, _ := applyErrorPages(errorPagesVhost, "webuser", pages)
	for _, want := range []string{
		"error_page 403 /__spikster_error/403.html;",
		"error_page 502 /__spikster_error/502.html;",
		"error_page 504 /__spikster_error/504.html;",
		"alias /home/webuser/.spikster/errors/504.html;",
	} {
		if !strings.Contains(got, want) {
			t.Fatalf("missing %q in config:\n%s", want, got)
		}
	}
}

func TestApplyErrorPagesAddsDirectivesToTlsBlock(t *testing.T) {
	config := errorPagesVhost + `server {
    listen 443 ssl;
    server_name example.com;
    root /home/webuser/web/public;
}
`
	got, _ := applyErrorPages(config, "webuser", map[string]string{"500": "oops"})
	if strings.Count(got, errorPagesStart) != 2 {
		t.Fatalf("expected a block in both server blocks:\n%s", got)
	}
	if strings.Count(got, "fastcgi_intercept_errors on;") != 2 {
		t.Fatalf("expected intercept errors in both server blocks:\n%s", got)
	}
}

func TestApplyErrorPagesIsIdempotent(t *testing.T) {
	pages := map[string]string{"404": "missing"}
	once, _ := applyErrorPages(errorPagesVhost, "webuser", pages)
	twice, changed := applyErrorPages(once, "webuser", pages)
	if changed || twice != once {
		t.Fatalf("second apply should not change the config:\n%s", twice)
	}
	if strings.Count(twice, errorPagesStart) != 1 {
		t.Fatalf("expected one marked block:\n%s", twice)
	}
}

func TestApplyErrorPagesReplacesBlock(t *testing.T) {
	first, _ := applyErrorPages(errorPagesVhost, "webuser", map[string]string{"404": "missing"})
	second, changed := applyErrorPages(first, "webuser", map[string]string{"503": "back soon"})
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(second, "error_page 404") || !strings.Contains(second, "error_page 503") {
		t.Fatalf("old error page still present:\n%s", second)
	}
	if strings.Count(second, errorPagesStart) != 1 {
		t.Fatalf("expected one marked block:\n%s", second)
	}
}

func TestApplyErrorPagesRemovesBlock(t *testing.T) {
	enabled, _ := applyErrorPages(errorPagesVhost, "webuser", map[string]string{"404": "missing"})
	disabled, changed := applyErrorPages(enabled, "webuser", map[string]string{})
	if !changed {
		t.Fatal("expected config to change")
	}
	if disabled != errorPagesVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyErrorPagesLeavesOtherDirectives(t *testing.T) {
	config := "server {\n    server_name example.com;\n    location / {\n        try_files $uri $uri/ =404;\n    }\n}\n"
	got, _ := applyErrorPages(config, "webuser", map[string]string{"404": "missing"})
	if !strings.Contains(got, "try_files $uri $uri/ =404;") {
		t.Fatalf("custom directive was lost:\n%s", got)
	}
}

func TestParseErrorPages(t *testing.T) {
	pages, err := ParseErrorPages(`{"404":"missing","500":"<h1>error</h1>","403":"no","502":"bad","504":"slow"}`)
	if err != nil {
		t.Fatalf("unexpected error: %v", err)
	}
	if pages["500"] != "<h1>error</h1>" || pages["504"] != "slow" || len(pages) != 5 {
		t.Fatalf("pages = %v", pages)
	}

	empty, err := ParseErrorPages("{}")
	if err != nil || len(empty) != 0 {
		t.Fatalf("empty input = %v, %v; want empty map", empty, err)
	}
}

func TestParseErrorPagesRejectsBadInput(t *testing.T) {
	cases := []struct {
		name string
		raw  string
		want string
	}{
		{"unknown status", `{"418":"no"}`, "invalid error page status"},
		{"empty page", `{"404":""}`, "is empty"},
		{"too large", `{"404":"` + strings.Repeat("x", maxErrorPageBytes+1) + `"}`, "is too large"},
		{"bad json", `{oops}`, "invalid error pages JSON"},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			_, err := ParseErrorPages(tc.raw)
			if err == nil || !strings.Contains(err.Error(), tc.want) {
				t.Fatalf("error = %v, want %q", err, tc.want)
			}
		})
	}
}

func TestWriteErrorPageFilesWritesAndRemovesStalePages(t *testing.T) {
	home := t.TempDir()
	previous := errorPagesHomeDir
	errorPagesHomeDir = home
	t.Cleanup(func() { errorPagesHomeDir = previous })

	dir := filepath.Join(home, "webuser", ".spikster", "errors")
	if err := os.MkdirAll(dir, 0755); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(dir, "500.html"), []byte("old"), 0644); err != nil {
		t.Fatal(err)
	}

	if err := writeErrorPageFiles("webuser", map[string]string{"404": "new page"}); err != nil {
		t.Fatalf("writeErrorPageFiles: %v", err)
	}
	data, err := os.ReadFile(filepath.Join(dir, "404.html"))
	if err != nil || string(data) != "new page" {
		t.Fatalf("404.html = %q, %v", data, err)
	}
	if _, err := os.Stat(filepath.Join(dir, "500.html")); !os.IsNotExist(err) {
		t.Fatalf("stale 500.html was not removed: %v", err)
	}
	entries, err := os.ReadDir(dir)
	if err != nil || len(entries) != 1 {
		t.Fatalf("expected only 404.html, got %v, %v", entries, err)
	}
}

func TestSetErrorPagesValidatesInputBeforeWriting(t *testing.T) {
	if err := SetErrorPages("bad;user", map[string]string{"404": "missing"}); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := SetErrorPages("webuser", map[string]string{"418": "no"}); err == nil || !strings.Contains(err.Error(), "invalid error page status") {
		t.Fatalf("error = %v, want invalid status", err)
	}
}
