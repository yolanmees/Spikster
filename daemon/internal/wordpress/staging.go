package wordpress

import (
	"bytes"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
)

var (
	dbNamePattern    = regexp.MustCompile(`(?m)^([ \t]*define\(\s*['"]DB_NAME['"]\s*,\s*)(['"])([^'"]*)(['"])`)
	validDBNameRegex = regexp.MustCompile(`^[A-Za-z0-9_]{1,64}$`)
)

type StagingCreateParams struct {
	Username   string
	SourcePath string
	Path       string
	Database   string
	From       string
	To         string
}

// StagingCreate copies a WordPress install into a new directory, points it at
// a cloned database and replaces the site URL with the staging URL.
func StagingCreate(p StagingCreateParams) (string, error) {
	if err := validateStagingPath(p.Username, p.SourcePath); err != nil {
		return "", err
	}
	if err := validateStagingPath(p.Username, p.Path); err != nil {
		return "", err
	}
	source := filepath.Clean(p.SourcePath)
	target := filepath.Clean(p.Path)
	if source == target {
		return "", fmt.Errorf("staging path must differ from source path")
	}
	if !validDBNameRegex.MatchString(p.Database) {
		return "", fmt.Errorf("invalid database name: %q", p.Database)
	}
	if err := validateDomain(p.From); err != nil {
		return "", err
	}
	if err := validateDomain(p.To); err != nil {
		return "", err
	}
	if p.From == p.To {
		return "", fmt.Errorf("staging domain must differ from site domain")
	}
	if info, err := os.Stat(source); err != nil || !info.IsDir() {
		return "", fmt.Errorf("source directory not found: %q", source)
	}
	if _, err := os.Stat(target); err == nil {
		return "", fmt.Errorf("staging path already exists: %q", target)
	} else if !os.IsNotExist(err) {
		return "", fmt.Errorf("staging path check failed: %w", err)
	}

	if out, err := exec.Command("cp", "-a", source, target).CombinedOutput(); err != nil {
		return "", fmt.Errorf("copy staging files failed: %w\n%s", err, strings.TrimSpace(string(out)))
	}
	if out, err := exec.Command("chown", "-R", "www-data:www-data", target).CombinedOutput(); err != nil {
		return "", fmt.Errorf("set staging ownership failed: %w\n%s", err, strings.TrimSpace(string(out)))
	}

	configPath := filepath.Join(target, "wp-config.php")
	config, err := os.ReadFile(configPath)
	if err != nil {
		return "", fmt.Errorf("read staging config: %w", err)
	}
	patched, err := replaceDBName(config, p.Database)
	if err != nil {
		return "", err
	}
	if err := os.WriteFile(configPath, patched, 0644); err != nil {
		return "", fmt.Errorf("write staging config: %w", err)
	}

	output, _, err := DomainReplace(p.Username, target, p.From, p.To, true)
	return output, err
}

type StagingPushParams struct {
	Username    string
	Path        string
	StagingPath string
	Parts       string
	From        string
	To          string
}

// StagingPush copies selected parts from staging to production. A database
// push runs a checked URL replace with a backup on the production install.
func StagingPush(p StagingPushParams) (string, error) {
	if err := validateStagingPath(p.Username, p.Path); err != nil {
		return "", err
	}
	if err := validateStagingPath(p.Username, p.StagingPath); err != nil {
		return "", err
	}
	target := filepath.Clean(p.Path)
	staging := filepath.Clean(p.StagingPath)
	if target == staging {
		return "", fmt.Errorf("staging path must differ from production path")
	}
	parts, err := parseStagingParts(p.Parts)
	if err != nil {
		return "", err
	}
	if err := validateDomain(p.From); err != nil {
		return "", err
	}
	if err := validateDomain(p.To); err != nil {
		return "", err
	}
	if p.From == p.To {
		return "", fmt.Errorf("staging domain must differ from site domain")
	}
	for _, dir := range []string{target, staging} {
		if info, err := os.Stat(dir); err != nil || !info.IsDir() {
			return "", fmt.Errorf("directory not found: %q", dir)
		}
	}

	var output []string
	if containsPart(parts, "uploads") {
		sourceUploads := filepath.Join(staging, "wp-content", "uploads")
		targetUploads := filepath.Join(target, "wp-content", "uploads")
		if info, err := os.Stat(sourceUploads); err != nil || !info.IsDir() {
			return "", fmt.Errorf("staging uploads not found: %q", sourceUploads)
		}
		if err := os.MkdirAll(targetUploads, 0755); err != nil {
			return "", fmt.Errorf("create uploads directory: %w", err)
		}
		if out, err := exec.Command("cp", "-a", sourceUploads+"/.", targetUploads+"/").CombinedOutput(); err != nil {
			return "", fmt.Errorf("push uploads failed: %w\n%s", err, strings.TrimSpace(string(out)))
		}
		output = append(output, "uploads pushed")
	}

	for _, part := range []string{"plugins", "themes"} {
		if !containsPart(parts, part) {
			continue
		}
		sourceDir := filepath.Join(staging, "wp-content", part)
		targetDir := filepath.Join(target, "wp-content", part)
		if info, err := os.Stat(sourceDir); err != nil || !info.IsDir() {
			return "", fmt.Errorf("staging %s not found: %q", part, sourceDir)
		}
		if err := os.MkdirAll(targetDir, 0755); err != nil {
			return "", fmt.Errorf("create %s directory: %w", part, err)
		}
		if out, err := exec.Command("cp", "-a", sourceDir+"/.", targetDir+"/").CombinedOutput(); err != nil {
			return "", fmt.Errorf("push %s failed: %w\n%s", part, err, strings.TrimSpace(string(out)))
		}
		output = append(output, part+" pushed")
	}

	if containsPart(parts, "database") {
		wpCli, err := findWPCLI()
		if err != nil {
			return "", err
		}
		dump, err := exec.Command("sudo", "-u", "www-data", wpCli, "db", "export", "-", "--path="+staging, "--allow-root").Output()
		if err != nil {
			return "", fmt.Errorf("staging database export failed: %w", err)
		}
		importCmd := exec.Command("sudo", "-u", "www-data", wpCli, "db", "import", "-", "--path="+target, "--allow-root")
		importCmd.Stdin = bytes.NewReader(dump)
		if out, err := importCmd.CombinedOutput(); err != nil {
			return "", fmt.Errorf("production database import failed: %w\n%s", err, strings.TrimSpace(string(out)))
		}
		replaced, backup, err := DomainReplace(p.Username, target, p.From, p.To, true)
		if err != nil {
			if backup != "" {
				return replaced, fmt.Errorf("%w\nBackup: %s", err, backup)
			}
			return replaced, err
		}
		output = append(output, "database pushed", replaced)
	}

	return strings.Join(output, "\n"), nil
}

func validateStagingPath(username, path string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := validatePath(path); err != nil {
		return err
	}
	clean := filepath.Clean(path)
	if !strings.HasPrefix(clean, "/home/"+username+"/") {
		return fmt.Errorf("path does not belong to user %q", username)
	}
	return nil
}

// StagingDelete removes a staging directory after checking it belongs to the
// site user and stays inside that user's home. It never follows a symlink.
func StagingDelete(username, path string) (string, error) {
	if err := validateStagingPath(username, path); err != nil {
		return "", err
	}
	target := filepath.Clean(path)
	home := filepath.Clean("/home/" + username)
	if target == home || !strings.HasPrefix(target+"/", home+"/") {
		return "", fmt.Errorf("staging path is not inside the user home")
	}
	info, err := os.Lstat(target)
	if err != nil {
		if os.IsNotExist(err) {
			return "staging path already absent", nil
		}
		return "", fmt.Errorf("staging path check failed: %w", err)
	}
	if !info.IsDir() || info.Mode()&os.ModeSymlink != 0 {
		return "", fmt.Errorf("staging path is not a real directory")
	}
	if err := os.RemoveAll(target); err != nil {
		return "", fmt.Errorf("remove staging files failed: %w", err)
	}
	return "staging files removed", nil
}

// replaceDBName changes only the DB_NAME constant in wp-config.php.
func replaceDBName(config []byte, dbName string) ([]byte, error) {
	if !validDBNameRegex.MatchString(dbName) {
		return nil, fmt.Errorf("invalid database name: %q", dbName)
	}
	matches := dbNamePattern.FindAllSubmatchIndex(config, -1)
	if len(matches) != 1 {
		return nil, fmt.Errorf("expected one DB_NAME constant in wp-config.php")
	}
	loc := matches[0]
	result := append([]byte{}, config[:loc[6]]...)
	result = append(result, []byte(dbName)...)
	result = append(result, config[loc[7]:]...)
	return result, nil
}

func parseStagingParts(raw string) ([]string, error) {
	allowed := map[string]bool{"database": true, "uploads": true, "plugins": true, "themes": true}
	seen := map[string]bool{}
	var parts []string
	for _, part := range strings.Split(raw, ",") {
		part = strings.ToLower(strings.TrimSpace(part))
		if part == "" {
			continue
		}
		if !allowed[part] {
			return nil, fmt.Errorf("disallowed staging part: %q", part)
		}
		if !seen[part] {
			seen[part] = true
			parts = append(parts, part)
		}
	}
	if len(parts) == 0 {
		return nil, fmt.Errorf("no staging parts selected")
	}
	sort.Strings(parts)
	return parts, nil
}

func containsPart(parts []string, name string) bool {
	for _, part := range parts {
		if part == name {
			return true
		}
	}
	return false
}
