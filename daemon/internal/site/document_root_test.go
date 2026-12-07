package site

import (
	"strings"
	"testing"
)

const documentRootVhost = `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
    location /assets {
        root /srv/assets;
    }
}
server {
    listen 443 ssl;
    server_name example.com;
    root /home/webuser/web/public;
}
`

func TestApplyDocumentRootRewritesHttpAndTlsVhosts(t *testing.T) {
	got, changed := applyDocumentRoot(documentRootVhost, "webuser", "/app/public")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "root /home/webuser/web/app/public;") != 2 {
		t.Fatalf("expected one new root per server block, got:\n%s", got)
	}
	if strings.Contains(got, "root /home/webuser/web/public;") {
		t.Fatalf("old root is still present:\n%s", got)
	}
	if !strings.Contains(got, "root /srv/assets;") {
		t.Fatalf("location root must stay untouched:\n%s", got)
	}
}

func TestApplyDocumentRootIsIdempotent(t *testing.T) {
	once, _ := applyDocumentRoot(documentRootVhost, "webuser", "/app/public")
	twice, changed := applyDocumentRoot(once, "webuser", "/app/public")
	if changed || twice != once {
		t.Fatalf("second apply should not change the config:\n%s", twice)
	}
}

func TestApplyDocumentRootUsesSiteHomeForEmptyRoot(t *testing.T) {
	got, changed := applyDocumentRoot(documentRootVhost, "webuser", "")
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Count(got, "root /home/webuser/web;") != 2 {
		t.Fatalf("expected site home root in both blocks, got:\n%s", got)
	}
}

func TestNormalizeDocumentRootValidation(t *testing.T) {
	valid := map[string]string{
		"":            "",
		"/":           "",
		"public":      "/public",
		"/app/public": "/app/public",
	}
	for input, want := range valid {
		got, err := normalizeDocumentRoot(input)
		if err != nil || got != want {
			t.Fatalf("normalizeDocumentRoot(%q) = %q, %v, want %q", input, got, err, want)
		}
	}

	for _, input := range []string{"../etc", "/app/../etc", "/foo//bar", "/foo; deny all;", "/foo bar", "/foo\\bar", strings.Repeat("/a", 200)} {
		if _, err := normalizeDocumentRoot(input); err == nil {
			t.Fatalf("normalizeDocumentRoot(%q) should fail", input)
		}
	}
}

func TestSetDocumentRootValidatesInputBeforeFileAccess(t *testing.T) {
	if err := SetDocumentRoot("bad;user", "/public"); err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
	if err := SetDocumentRoot("webuser", "../etc"); err == nil || !strings.Contains(err.Error(), "invalid document root") {
		t.Fatalf("error = %v, want invalid document root", err)
	}
}
