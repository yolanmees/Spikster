package wordpress

import (
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strings"
	"time"
)

var domainPattern = regexp.MustCompile(`^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$`)

// validateDomain accepts plain hostnames only. No scheme, path, port or user info.
func validateDomain(domain string) error {
	domain = strings.ToLower(strings.TrimSpace(domain))
	if len(domain) > 253 || !domainPattern.MatchString(domain) {
		return fmt.Errorf("invalid domain: %q", domain)
	}
	return nil
}

// buildDomainReplaceArgs uses separate arguments and never passes a shell string.
func buildDomainReplaceArgs(wpCli, path, from, to string, dryRun bool) []string {
	args := []string{
		"-u", "www-data", wpCli, "search-replace", from, to,
		"--all-tables", "--precise", "--skip-columns=guid",
		"--path=" + path, "--allow-root",
	}
	if dryRun {
		args = append(args, "--dry-run")
	}
	return args
}

// DomainReplace previews a search and replace, then applies it after saving a database backup.
// The panel passes apply=false for a preview and apply=true to write the change.
func DomainReplace(username, path, from, to string, apply bool) (string, string, error) {
	from = strings.ToLower(strings.TrimSpace(from))
	to = strings.ToLower(strings.TrimSpace(to))
	if err := validateDomain(from); err != nil {
		return "", "", err
	}
	if err := validateDomain(to); err != nil {
		return "", "", err
	}
	if from == to {
		return "", "", fmt.Errorf("old and new domains are the same")
	}
	if err := validateUsername(username); err != nil {
		return "", "", err
	}
	if err := validatePath(path); err != nil {
		return "", "", err
	}
	cleanPath := filepath.Clean(path)
	if !strings.HasPrefix(cleanPath, "/home/"+username+"/") {
		return "", "", fmt.Errorf("path does not belong to user %q", username)
	}

	wpCli, err := findWPCLI()
	if err != nil {
		return "", "", err
	}

	previewOut, err := exec.Command("sudo", buildDomainReplaceArgs(wpCli, cleanPath, from, to, true)...).CombinedOutput()
	preview := strings.TrimSpace(string(previewOut))
	if err != nil {
		return preview, "", fmt.Errorf("domain replace preview failed: %w\n%s", err, preview)
	}
	if !apply {
		return preview, "", nil
	}

	backupDir := filepath.Join("/home", username, "backups")
	if err := os.MkdirAll(backupDir, 0700); err != nil {
		return preview, "", fmt.Errorf("create backup directory: %w", err)
	}
	backupFile := filepath.Join(backupDir, fmt.Sprintf("wordpress-domain-%s-%d.sql", from, time.Now().Unix()))

	dump, err := exec.Command("sudo", "-u", "www-data", wpCli, "db", "export", "-", "--path="+cleanPath, "--allow-root").Output()
	if err != nil {
		return preview, "", fmt.Errorf("database backup failed: %w", err)
	}
	if err := os.WriteFile(backupFile, dump, 0600); err != nil {
		return preview, "", fmt.Errorf("save database backup: %w", err)
	}
	_ = exec.Command("chown", "www-data:www-data", backupFile).Run()

	replaceOut, err := exec.Command("sudo", buildDomainReplaceArgs(wpCli, cleanPath, from, to, false)...).CombinedOutput()
	out := strings.TrimSpace(string(replaceOut))
	if err != nil {
		return out, backupFile, fmt.Errorf("domain replace failed: %w\n%s\nBackup: %s", err, out, backupFile)
	}

	return out, backupFile, nil
}
