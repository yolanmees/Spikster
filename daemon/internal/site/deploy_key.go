package site

import (
	"encoding/base64"
	"fmt"
	"os"
	"path/filepath"
	"strings"
)

const deployKeyFileName = "id_ed25519_spikster"

// deployKeyHome is a variable so tests can point key paths at a temp dir.
var deployKeyHome = "/home"

func deployKeyPaths(username string) (string, string, error) {
	if err := validateUsername(username); err != nil {
		return "", "", err
	}

	dir := filepath.Join(deployKeyHome, username, ".ssh")
	return filepath.Join(dir, deployKeyFileName), filepath.Join(dir, deployKeyFileName+".pub"), nil
}

// ValidateDeployPublicKey accepts one OpenSSH ed25519 public key and nothing else.
func ValidateDeployPublicKey(key string) error {
	key = strings.TrimSpace(key)
	if key == "" || len(key) > 1024 || strings.ContainsAny(key, "\r\n\x00") {
		return fmt.Errorf("invalid public key")
	}

	parts := strings.Fields(key)
	if len(parts) < 2 || len(parts) > 3 || parts[0] != "ssh-ed25519" {
		return fmt.Errorf("expected one ssh-ed25519 public key")
	}

	blob, err := base64.StdEncoding.DecodeString(parts[1])
	if err != nil || len(blob) < 16 {
		return fmt.Errorf("invalid public key data")
	}

	return nil
}

// GenerateDeployKey creates one site scoped ed25519 key on the server.
// The private key never leaves the server.
func GenerateDeployKey(username string) (string, error) {
	private, public, err := deployKeyPaths(username)
	if err != nil {
		return "", err
	}

	if !fileExists(private) || !fileExists(public) {
		for _, path := range []string{private, public} {
			if err := os.Remove(path); err != nil && !os.IsNotExist(err) {
				return "", fmt.Errorf("remove old deploy key: %w", err)
			}
		}

		if out, err := runAs(username, "mkdir", "-p", filepath.Dir(private)); err != nil {
			return "", fmt.Errorf("create .ssh: %s: %w", strings.TrimSpace(out), err)
		}
		if out, err := runAs(username, "ssh-keygen", "-q", "-t", "ed25519", "-N", "",
			"-C", "spikster:"+username, "-f", private); err != nil {
			return "", fmt.Errorf("ssh-keygen: %s: %w", strings.TrimSpace(out), err)
		}
	}

	data, err := os.ReadFile(public)
	if err != nil {
		return "", fmt.Errorf("read public key: %w", err)
	}

	key := strings.TrimSpace(string(data))
	if err := ValidateDeployPublicKey(key); err != nil {
		return "", err
	}

	return key, nil
}

// RemoveDeployKey deletes both files from the site user.
func RemoveDeployKey(username string) error {
	private, public, err := deployKeyPaths(username)
	if err != nil {
		return err
	}

	for _, path := range []string{private, public} {
		if err := os.Remove(path); err != nil && !os.IsNotExist(err) {
			return fmt.Errorf("remove deploy key: %w", err)
		}
	}

	return nil
}

func fileExists(path string) bool {
	_, err := os.Stat(path)
	return err == nil
}
