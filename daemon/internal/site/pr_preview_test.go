package site

import (
	"strings"
	"testing"
)

func TestValidatePrPreviewNumber(t *testing.T) {
	for _, pr := range []int{1, 12, 99} {
		if err := validatePrPreviewNumber(pr); err != nil {
			t.Fatalf("pr %d rejected: %v", pr, err)
		}
	}
	for _, pr := range []int{-1, 0, 100, 1000} {
		if validatePrPreviewNumber(pr) == nil {
			t.Fatalf("pr %d accepted", pr)
		}
	}
}

func TestValidatePrPreviewPort(t *testing.T) {
	if err := validatePrPreviewPort(8201); err != nil {
		t.Fatalf("valid port rejected: %v", err)
	}
	for _, port := range []int{0, 80, 8101, 8200, 65536} {
		if err := validatePrPreviewPort(port); err == nil {
			t.Fatalf("port %d accepted", port)
		}
	}
}

func TestValidatePrPreviewParams(t *testing.T) {
	valid := PrPreviewParams{
		Username:    "webuser",
		PullRequest: 42,
		RepoURL:     "git@github.com:user/repo.git",
		Branch:      "feature/pr-42",
		PHP:         "8.4",
		Port:        8242,
	}
	if err := validatePrPreviewParams(valid); err != nil {
		t.Fatalf("valid params rejected: %v", err)
	}

	bad := valid
	bad.Username = "webuser; id"
	if err := validatePrPreviewParams(bad); err == nil {
		t.Fatal("bad username accepted")
	}
	bad = valid
	bad.Branch = "feature; id"
	if err := validatePrPreviewParams(bad); err == nil {
		t.Fatal("bad branch accepted")
	}
	bad = valid
	bad.PullRequest = 100
	if err := validatePrPreviewParams(bad); err == nil {
		t.Fatal("big PR number accepted")
	}
}

func TestPrPreviewVhostUsesOwnPortAndRoot(t *testing.T) {
	got := prPreviewVhost(Site{Username: "webuser", PHP: "8.4"}, 42, 8242, "/home/webuser/previews/pr-42/dist")

	for _, want := range []string{
		"listen 8242;",
		"root /home/webuser/previews/pr-42/dist;",
		"fastcgi_pass unix:/var/run/php/php8.4-fpm-webuser.sock;",
	} {
		if !strings.Contains(got, want) {
			t.Fatalf("vhost missing %q:\n%s", want, got)
		}
	}
	if strings.Contains(got, "443 ssl") {
		t.Fatalf("PR preview must stay http only:\n%s", got)
	}
}

func TestPrPreviewWebRootUsesPublishDir(t *testing.T) {
	p := PrPreviewParams{Username: "webuser", PullRequest: 7, PublishDir: "dist"}
	root, err := prPreviewWebRoot(p)
	if err != nil || root != "/home/webuser/previews/pr-7/dist" {
		t.Fatalf("root = %q, %v", root, err)
	}

	p.PublishDir = ""
	root, err = prPreviewWebRoot(p)
	if err != nil || root != "/home/webuser/previews/pr-7" {
		t.Fatalf("default root = %q, %v", root, err)
	}
}

func TestPrPreviewPathsAreSeparatePerNumber(t *testing.T) {
	a, aEnabled := prPreviewPaths("webuser", 1)
	b, bEnabled := prPreviewPaths("webuser", 2)
	if a == b || aEnabled == bEnabled || !strings.Contains(a, "pr-webuser-1") || !strings.Contains(b, "pr-webuser-2") {
		t.Fatalf("paths collide: %s %s", a, b)
	}
}

func TestParsePrPreviewNumber(t *testing.T) {
	got, err := ParsePrPreviewNumber("42")
	if err != nil || got != 42 {
		t.Fatalf("parsed = %d, %v", got, err)
	}
	for _, value := range []string{"", "abc", "0", "100", "42; id"} {
		if _, err := ParsePrPreviewNumber(value); err == nil {
			t.Fatalf("value %q accepted", value)
		}
	}
}
