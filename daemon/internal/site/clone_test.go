package site

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func cloneRequest() CloneRequest {
	return CloneRequest{
		SourceUsername: "oldsite",
		SourceDBName:   "oldsite",
		SourceBasepath: "/public",
		Target: Site{
			Username: "newsite",
			DBName:   "newsite",
			Domain:   "new.example.com",
			PHP:      "8.4",
			Basepath: "/public",
			DBRoot:   "secret",
		},
	}
}

func TestCloneValidationBeforeSideEffects(t *testing.T) {
	tests := []struct {
		name string
		edit func(*CloneRequest)
		want string
	}{
		{"bad source username", func(r *CloneRequest) { r.SourceUsername = "old;site" }, "invalid username"},
		{"bad target username", func(r *CloneRequest) { r.Target.Username = "bad;user" }, "invalid username"},
		{"same username", func(r *CloneRequest) { r.SourceUsername = r.Target.Username }, "must differ"},
		{"same database", func(r *CloneRequest) { r.SourceDBName = r.Target.DBName }, "must differ"},
		{"bad source db name", func(r *CloneRequest) { r.SourceDBName = "old;db" }, "invalid db name"},
		{"bad target db name", func(r *CloneRequest) { r.Target.DBName = "new;db" }, "invalid db name"},
		{"bad domain", func(r *CloneRequest) { r.Target.Domain = "bad;domain" }, "invalid domain"},
		{"source basepath traversal", func(r *CloneRequest) { r.SourceBasepath = "../../etc" }, "escapes the site root"},
		{"target basepath traversal", func(r *CloneRequest) { r.Target.Basepath = "/../etc" }, "escapes the site root"},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			r := cloneRequest()
			tt.edit(&r)
			err := r.Validate()
			if err == nil || !strings.Contains(err.Error(), tt.want) {
				t.Fatalf("Validate() error = %v, want %q", err, tt.want)
			}
		})
	}
}

func TestCloneAcceptsValidRequest(t *testing.T) {
	if err := cloneRequest().Validate(); err != nil {
		t.Fatalf("Validate() error = %v, want nil", err)
	}
}

func TestWebRootFor(t *testing.T) {
	got, err := webRootFor("newsite", "/public")
	if err != nil || got != "/home/newsite/web/public" {
		t.Fatalf("webRootFor() = %q, %v", got, err)
	}
	got, err = webRootFor("newsite", "")
	if err != nil || got != "/home/newsite/web" {
		t.Fatalf("webRootFor(empty) = %q, %v", got, err)
	}
}

func TestCopyTreeCopiesFilesAndHiddenFiles(t *testing.T) {
	root := t.TempDir()
	src := filepath.Join(root, "source")
	dst := filepath.Join(root, "target")
	if err := os.MkdirAll(filepath.Join(src, "nested"), 0755); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(src, "index.php"), []byte("hello"), 0644); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(src, "nested", ".env"), []byte("secret"), 0600); err != nil {
		t.Fatal(err)
	}
	if err := os.Symlink("index.php", filepath.Join(src, "latest.php")); err != nil {
		t.Fatal(err)
	}

	if err := copyTree(src, dst); err != nil {
		t.Fatalf("copyTree() error = %v", err)
	}
	index, err := os.ReadFile(filepath.Join(dst, "index.php"))
	if err != nil || string(index) != "hello" {
		t.Fatalf("index.php = %q, %v", index, err)
	}
	env, err := os.ReadFile(filepath.Join(dst, "nested", ".env"))
	if err != nil || string(env) != "secret" {
		t.Fatalf("nested .env = %q, %v", env, err)
	}
	info, err := os.Lstat(filepath.Join(dst, "latest.php"))
	if err != nil || info.Mode()&os.ModeSymlink == 0 {
		t.Fatalf("symlink was not copied: %v", err)
	}
}

func TestRemoveWelcomePageKeepsRealIndex(t *testing.T) {
	root := t.TempDir()
	path := filepath.Join(root, "index.php")

	if err := os.WriteFile(path, []byte(welcomeHTML), 0644); err != nil {
		t.Fatal(err)
	}
	if err := removeWelcomePage(root); err != nil {
		t.Fatal(err)
	}
	if _, err := os.Stat(path); !os.IsNotExist(err) {
		t.Fatalf("welcome page was not removed: %v", err)
	}

	if err := os.WriteFile(path, []byte("<?php real app"), 0644); err != nil {
		t.Fatal(err)
	}
	if err := removeWelcomePage(root); err != nil {
		t.Fatal(err)
	}
	data, err := os.ReadFile(path)
	if err != nil || string(data) != "<?php real app" {
		t.Fatalf("real index changed: %q, %v", data, err)
	}
}

func TestCopyDatabaseRejectsUnsafeInput(t *testing.T) {
	if err := copyDatabase("pass\nsecond=1", "oldsite", "newsite"); err == nil || !strings.Contains(err.Error(), "invalid db root password") {
		t.Fatalf("copyDatabase() error = %v, want invalid db root password", err)
	}
	if err := copyDatabase("secret", "old;site", "newsite"); err == nil || !strings.Contains(err.Error(), "invalid db name") {
		t.Fatalf("copyDatabase() error = %v, want invalid db name", err)
	}
}
