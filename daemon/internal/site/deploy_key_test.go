package site

import (
	"path/filepath"
	"strings"
	"testing"
)

const testDeployPublicKey = "ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJO7V9hMdkC1IitmoZpbRcf4wKgCk75isJmqaxGXBSFk spikster:test"

func TestValidateDeployPublicKey(t *testing.T) {
	if err := ValidateDeployPublicKey(testDeployPublicKey); err != nil {
		t.Fatalf("valid key rejected: %v", err)
	}

	bad := []string{
		"",
		"not a key",
		"ssh-rsa AAAAC3NzaC1lZDI1NTE5AAAAIJO7V9hMdkC1IitmoZpbRcf4wKgCk75isJmqaxGXBSFk",
		"ssh-ed25519 !!!!",
		testDeployPublicKey + "\nssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJO7V9hMdkC1IitmoZpbRcf4wKgCk75isJmqaxGXBSFk",
	}
	for _, key := range bad {
		if err := ValidateDeployPublicKey(key); err == nil {
			t.Errorf("ValidateDeployPublicKey(%q) error = nil, want error", key)
		}
	}
}

func TestDeployKeyPathsStayInsideSite(t *testing.T) {
	old := deployKeyHome
	deployKeyHome = t.TempDir()
	defer func() { deployKeyHome = old }()

	private, public, err := deployKeyPaths("webuser")
	if err != nil {
		t.Fatalf("deployKeyPaths error = %v", err)
	}
	dir := filepath.Join(deployKeyHome, "webuser", ".ssh")
	if private != filepath.Join(dir, deployKeyFileName) || public != filepath.Join(dir, deployKeyFileName+".pub") {
		t.Fatalf("paths = %q, %q", private, public)
	}

	for _, username := range []string{"", "../root", "Bad", "a", "user;rm"} {
		if _, _, err := deployKeyPaths(username); err == nil {
			t.Errorf("deployKeyPaths(%q) error = nil, want error", username)
		}
	}
}

func TestGitDeployCommandUsesSiteKey(t *testing.T) {
	old := deployKeyHome
	deployKeyHome = "/home"
	defer func() { deployKeyHome = old }()

	got, err := gitDeployCommand("webuser", true, "git", "fetch", "origin")
	if err != nil {
		t.Fatalf("gitDeployCommand error = %v", err)
	}
	want := "GIT_SSH_COMMAND='ssh -i /home/webuser/.ssh/id_ed25519_spikster -o IdentitiesOnly=yes -o BatchMode=yes' 'git' 'fetch' 'origin'"
	if got != want {
		t.Fatalf("gitDeployCommand = %q, want %q", got, want)
	}

	plain, err := gitDeployCommand("webuser", false, "git", "fetch", "origin")
	if err != nil || strings.Contains(plain, "GIT_SSH_COMMAND") {
		t.Fatalf("plain command = %q, %v", plain, err)
	}

	if _, err := gitDeployCommand("bad user", true, "git", "fetch"); err == nil {
		t.Error("gitDeployCommand with bad username error = nil, want error")
	}
}
