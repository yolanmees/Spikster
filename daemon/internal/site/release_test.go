package site

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestValidateReleaseParams(t *testing.T) {
	valid := ReleaseParams{
		Username:     "webuser",
		RepoURL:      "git@github.com:user/repo.git",
		Branch:       "feature/one",
		PHP:          "8.4",
		BuildCommand: "npm run build",
		PublishDir:   "dist",
	}
	if err := validateReleaseParams(valid); err != nil {
		t.Fatalf("valid params rejected: %v", err)
	}

	bad := valid
	bad.Username = "webuser; rm -rf /"
	if err := validateReleaseParams(bad); err == nil {
		t.Fatal("bad username accepted")
	}
	bad = valid
	bad.RepoURL = "https://example.com/repo.git; id"
	if err := validateReleaseParams(bad); err == nil {
		t.Fatal("bad repo URL accepted")
	}
	bad = valid
	bad.Branch = "main; id"
	if err := validateReleaseParams(bad); err == nil {
		t.Fatal("bad branch accepted")
	}
	bad = valid
	bad.BuildCommand = "npm run build && rm -rf /"
	if err := validateReleaseParams(bad); err == nil {
		t.Fatal("chained build command accepted")
	}
	bad = valid
	bad.PublishDir = "../etc"
	if err := validateReleaseParams(bad); err == nil {
		t.Fatal("traversing publish dir accepted")
	}
}

func TestReleaseCommandEscapesPaths(t *testing.T) {
	p := ReleaseParams{
		Username:     "webuser",
		RepoURL:      "git@github.com:user/repo.git",
		Branch:       "main",
		BuildCommand: "npm run build",
	}
	dir := "/home/webuser/releases/release-1"
	got := releaseCommand(p, dir)

	for _, want := range []string{
		"git clone --branch 'main' 'git@github.com:user/repo.git' '" + dir + "'",
		"cd '" + dir + "' && npm run build",
	} {
		if !strings.Contains(got, want) {
			t.Fatalf("release command missing %q:\n%s", want, got)
		}
	}
}

func TestReleaseShellScopesDeployKey(t *testing.T) {
	p := ReleaseParams{Username: "webuser", DeployKey: true}
	got := releaseShell(p, "git clone x y")

	if !strings.HasPrefix(got, "GIT_SSH_COMMAND=") || !strings.Contains(got, "IdentitiesOnly=yes") {
		t.Fatalf("deploy key not scoped to git command: %s", got)
	}
	if !strings.Contains(got, "git clone x y") {
		t.Fatalf("original command missing: %s", got)
	}

	plain := releaseShell(ReleaseParams{Username: "webuser"}, "git clone x y")
	if plain != "git clone x y" {
		t.Fatalf("plain command changed: %s", plain)
	}
}

func TestActivateSymlinkSwapsOneLink(t *testing.T) {
	dir := t.TempDir()
	link := filepath.Join(dir, "current")

	first := filepath.Join(dir, "release-one")
	if err := os.MkdirAll(first, 0755); err != nil {
		t.Fatal(err)
	}
	if err := activateSymlink(link, first); err != nil {
		t.Fatal(err)
	}
	target, err := os.Readlink(link)
	if err != nil || target != first {
		t.Fatalf("link = %q, %v; want %q", target, err, first)
	}

	second := filepath.Join(dir, "release-two")
	if err := os.MkdirAll(second, 0755); err != nil {
		t.Fatal(err)
	}
	if err := activateSymlink(link, second); err != nil {
		t.Fatal(err)
	}
	target, err = os.Readlink(link)
	if err != nil || target != second {
		t.Fatalf("link = %q, %v; want %q", target, err, second)
	}
	if _, err := os.Lstat(link + ".next"); !os.IsNotExist(err) {
		t.Fatalf("temporary link left behind: %v", err)
	}
}

func TestReleaseNginxRoot(t *testing.T) {
	for input, want := range map[string]string{
		"":             "/current",
		"dist":         "/current/dist",
		"public/build": "/current/public/build",
	} {
		got, err := releaseNginxRoot(input)
		if err != nil || got != want {
			t.Fatalf("releaseNginxRoot(%q) = %q, %v; want %q", input, got, err, want)
		}
	}

	for _, input := range []string{"../etc", "dist/../etc"} {
		if _, err := releaseNginxRoot(input); err == nil {
			t.Fatalf("releaseNginxRoot(%q) should fail", input)
		}
	}
}
