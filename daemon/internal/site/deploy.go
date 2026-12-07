package site

import (
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strings"
)

// DeployParams holds the parameters for a site deployment.
type DeployParams struct {
	Username     string // system user for the site
	RepoURL      string // git repository URL
	Branch       string // git branch/tag to deploy
	PHP          string // PHP version (e.g. "8.3")
	DeployKey    bool   // use the site deploy key for SSH git access
	Composer     bool   // run composer install
	NPM          bool   // run npm install && npm run build
	ArtisanMig   bool   // run php artisan migrate --force
	ArtisanCache bool   // run php artisan cache:clear && config:clear && view:clear
	BuildCommand string // optional short build command
	PublishDir   string // optional publish directory inside the site
}

// Deploy runs a full site deployment: git clone/pull, composer, npm, artisan.
func Deploy(p DeployParams) (string, error) {
	if err := validateDeployParams(p); err != nil {
		return "", err
	}

	siteRoot := filepath.Join("/home", p.Username, "git")
	webRoot := filepath.Join("/home", p.Username, "web")

	// Determine if this is a fresh clone or a pull
	gitDir := filepath.Join(siteRoot, ".git")
	if _, err := os.Stat(gitDir); os.IsNotExist(err) {
		// Fresh clone
		if _, err := os.Stat(siteRoot); err == nil {
			// Remove existing (non-git) directory
			if err := os.RemoveAll(siteRoot); err != nil {
				return "", fmt.Errorf("remove existing dir: %w", err)
			}
		}
		if out, err := runGitAs(p.Username, p.DeployKey, "git", "clone", "--branch", p.Branch, p.RepoURL, siteRoot); err != nil {
			return "", fmt.Errorf("git clone: %s: %w", strings.TrimSpace(out), err)
		}
	} else {
		// Existing repo — pull
		if out, err := runGitAs(p.Username, p.DeployKey, "git", "-C", siteRoot, "fetch", "origin"); err != nil {
			return "", fmt.Errorf("git fetch: %s: %w", strings.TrimSpace(out), err)
		}
		if out, err := runGitAs(p.Username, p.DeployKey, "git", "-C", siteRoot, "checkout", p.Branch); err != nil {
			return "", fmt.Errorf("git checkout: %s: %w", strings.TrimSpace(out), err)
		}
		if out, err := runGitAs(p.Username, p.DeployKey, "git", "-C", siteRoot, "pull", "origin", p.Branch); err != nil {
			return "", fmt.Errorf("git pull: %s: %w", strings.TrimSpace(out), err)
		}
	}

	// Run composer if enabled and composer.json exists
	if p.Composer {
		composerJSON := filepath.Join(siteRoot, "composer.json")
		if _, err := os.Stat(composerJSON); err == nil {
			cmd := exec.Command("su", "-", p.Username, "-c",
				fmt.Sprintf("cd %s && composer install --no-dev --optimize-autoloader --no-interaction", shellEsc(siteRoot)))
			if out, err := cmd.CombinedOutput(); err != nil {
				return "", fmt.Errorf("composer install: %s: %w", strings.TrimSpace(string(out)), err)
			}
		}
	}

	// Run npm if enabled and package.json exists
	if p.NPM {
		pkgJSON := filepath.Join(siteRoot, "package.json")
		if _, err := os.Stat(pkgJSON); err == nil {
			cmd := exec.Command("su", "-", p.Username, "-c",
				fmt.Sprintf("cd %s && npm install && npm run build", shellEsc(siteRoot)))
			if out, err := cmd.CombinedOutput(); err != nil {
				return "", fmt.Errorf("npm install/build: %s: %w", strings.TrimSpace(string(out)), err)
			}
		}
	}

	// Sync files from git dir to web root (preserving user files)
	if err := syncToWeb(p.Username, siteRoot, webRoot); err != nil {
		return "", fmt.Errorf("sync: %w", err)
	}

	// Run php artisan commands if enabled
	if p.ArtisanMig {
		artisan := filepath.Join(webRoot, "artisan")
		if _, err := os.Stat(artisan); err == nil {
			cmd := exec.Command("su", "-", p.Username, "-c",
				fmt.Sprintf("cd %s && php%s artisan migrate --force --no-interaction", shellEsc(webRoot), p.PHP))
			if out, err := cmd.CombinedOutput(); err != nil {
				return "", fmt.Errorf("artisan migrate: %s: %w", strings.TrimSpace(string(out)), err)
			}
		}
	}
	if p.ArtisanCache {
		artisan := filepath.Join(webRoot, "artisan")
		if _, err := os.Stat(artisan); err == nil {
			cmd := exec.Command("su", "-", p.Username, "-c",
				fmt.Sprintf("cd %s && php%s artisan cache:clear && php%s artisan config:clear && php%s artisan view:clear",
					shellEsc(webRoot), p.PHP, p.PHP, p.PHP))
			if out, err := cmd.CombinedOutput(); err != nil {
				return "", fmt.Errorf("artisan cache clear: %s: %w", strings.TrimSpace(string(out)), err)
			}
		}
	}

	// Run the saved build command as the site user when one is configured.
	if p.BuildCommand != "" {
		if err := validateBuildCommand(p.BuildCommand); err != nil {
			return "", err
		}
		cmd := exec.Command("su", "-", p.Username, "-c",
			fmt.Sprintf("cd %s && %s", shellEsc(siteRoot), p.BuildCommand))
		if out, err := cmd.CombinedOutput(); err != nil {
			return "", fmt.Errorf("build command: %s: %w", strings.TrimSpace(string(out)), err)
		}
	}

	// Point nginx at the saved publish directory when one is configured.
	if p.PublishDir != "" {
		dir, err := normalizePublishDir(p.PublishDir)
		if err != nil {
			return "", err
		}
		if err := SetDocumentRoot(p.Username, dir); err != nil {
			return "", fmt.Errorf("publish dir: %w", err)
		}
	}

	// Reload php-fpm
	if err := run("systemctl", "reload", fmt.Sprintf("php%s-fpm", p.PHP)); err != nil {
		return "", fmt.Errorf("reload php-fpm: %w", err)
	}

	return "deployed", nil
}

// Rollback resets the git repo to a specific commit and syncs to web.
func DeployRollback(username string, commitHash string) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}
	if !safeCommitHash(commitHash) {
		return "", fmt.Errorf("invalid commit hash: %q", commitHash)
	}

	siteRoot := filepath.Join("/home", username, "git")
	webRoot := filepath.Join("/home", username, "web")

	if out, err := runAs(username, "git", "-C", siteRoot, "reset", "--hard", commitHash); err != nil {
		return "", fmt.Errorf("git reset: %s: %w", strings.TrimSpace(out), err)
	}

	if err := syncToWeb(username, siteRoot, webRoot); err != nil {
		return "", fmt.Errorf("sync: %w", err)
	}

	return "rolled back", nil
}

// DeployHistory returns the last N git log entries.
func DeployHistory(username string, count int) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}
	siteRoot := filepath.Join("/home", username, "git")
	out, err := runAs(username, "git", "-C", siteRoot, "log", "--oneline", fmt.Sprintf("-%d", count))
	if err != nil {
		return "", fmt.Errorf("git log: %s: %w", strings.TrimSpace(out), err)
	}
	return strings.TrimSpace(out), nil
}

// ─── helpers ──────────────────────────────────────────────────────────────────

func validateDeployParams(p DeployParams) error {
	if err := validateUsername(p.Username); err != nil {
		return err
	}
	if p.RepoURL == "" {
		return fmt.Errorf("repo_url is required")
	}
	if !safeRepoURL(p.RepoURL) {
		return fmt.Errorf("invalid repo URL: %q", p.RepoURL)
	}
	if p.Branch == "" {
		return fmt.Errorf("branch is required")
	}
	if !safeBranchName(p.Branch) {
		return fmt.Errorf("invalid branch name: %q", p.Branch)
	}
	if p.PHP != "" && !isAllowedPHP(p.PHP) {
		return fmt.Errorf("invalid PHP version: %q", p.PHP)
	}
	return nil
}

func safeRepoURL(url string) bool {
	// Only allow https://, git@, ssh:// URLs
	return strings.HasPrefix(url, "https://") ||
		strings.HasPrefix(url, "git@") ||
		strings.HasPrefix(url, "ssh://")
}

func safeBranchName(name string) bool {
	// Allow letters, digits, /, -, _, .
	for _, c := range name {
		if !((c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') ||
			(c >= '0' && c <= '9') || c == '/' || c == '-' || c == '_' || c == '.') {
			return false
		}
	}
	return len(name) > 0 && len(name) <= 255
}

func safeCommitHash(hash string) bool {
	for _, c := range hash {
		if !((c >= 'a' && c <= 'f') || (c >= '0' && c <= '9')) {
			return false
		}
	}
	return len(hash) >= 7 && len(hash) <= 40
}

// validateBuildCommand allows only short plain commands with simple arguments.
// Shell chaining and expansion stay out so a saved setting cannot run a second
// command or read files outside the site.
func validateBuildCommand(command string) error {
	command = strings.TrimSpace(command)
	if command == "" || len(command) > 500 {
		return fmt.Errorf("invalid build command")
	}
	if strings.ContainsAny(command, "\n\r;`|$><&()!\\\"'") {
		return fmt.Errorf("unsafe build command")
	}
	parts := strings.Fields(command)
	for _, part := range parts {
		if !buildCommandPart.MatchString(part) {
			return fmt.Errorf("unsafe build command part %q", part)
		}
	}
	return nil
}

var buildCommandPart = regexp.MustCompile(`^\.{0,2}/?[A-Za-z0-9][A-Za-z0-9._/-]*$|^--[A-Za-z0-9][A-Za-z0-9._-]*$`)

// normalizePublishDir returns a path inside the site web root.
func normalizePublishDir(dir string) (string, error) {
	dir = strings.TrimSpace(strings.TrimPrefix(dir, "/"))
	if dir == "" || len(dir) > 255 || strings.Contains(dir, "..") || strings.Contains(dir, `\`) {
		return "", fmt.Errorf("invalid publish dir %q", dir)
	}
	if strings.HasPrefix(dir, "home/") {
		return "", fmt.Errorf("invalid publish dir %q", dir)
	}
	for _, part := range strings.Split(dir, "/") {
		if !documentRootSegment.MatchString(part) {
			return "", fmt.Errorf("invalid publish dir %q", dir)
		}
	}
	return "/" + dir, nil
}

func isAllowedPHP(version string) bool {
	switch version {
	case "8.2", "8.3", "8.4":
		return true
	}
	return false
}

func runAs(username string, args ...string) (string, error) {
	suArgs := []string{"-", username, "-c"}
	cmdStr := strings.Join(quoteArgs(args), " ")
	cmd := exec.Command("su", append(suArgs, cmdStr)...)
	out, err := cmd.CombinedOutput()
	if err != nil {
		return string(out), err
	}
	return string(out), nil
}

// gitDeployCommand builds the shell command used for git operations.
// A deploy key is passed as GIT_SSH_COMMAND so it is only used by these calls.
func gitDeployCommand(username string, useKey bool, args ...string) (string, error) {
	cmd := strings.Join(quoteArgs(args), " ")
	if !useKey {
		return cmd, nil
	}

	private, _, err := deployKeyPaths(username)
	if err != nil {
		return "", err
	}

	sshCommand := "ssh -i " + private + " -o IdentitiesOnly=yes -o BatchMode=yes"
	return "GIT_SSH_COMMAND=" + shellEsc(sshCommand) + " " + cmd, nil
}

func runGitAs(username string, useKey bool, args ...string) (string, error) {
	cmdStr, err := gitDeployCommand(username, useKey, args...)
	if err != nil {
		return "", err
	}

	out, err := runAsWithCommand(username, cmdStr)
	return out, err
}

func runAsWithCommand(username, cmdStr string) (string, error) {
	cmd := exec.Command("su", "-", username, "-c", cmdStr)
	out, err := cmd.CombinedOutput()
	if err != nil {
		return string(out), err
	}
	return string(out), nil
}

func quoteArgs(args []string) []string {
	quoted := make([]string, len(args))
	for i, a := range args {
		quoted[i] = "'" + strings.ReplaceAll(a, "'", "'\\''") + "'"
	}
	return quoted
}

func shellEsc(s string) string {
	return "'" + strings.ReplaceAll(s, "'", "'\\''") + "'"
}

// syncToWeb copies files from git dir to web root using rsync,
// excluding .git directory and preserving user ownership.
func syncToWeb(username, src, dst string) error {
	os.MkdirAll(dst, 0755)
	cmd := exec.Command("rsync", "-a", "--delete", "--exclude=.git", "--exclude=node_modules",
		src+"/", dst+"/")
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("rsync: %s: %w", strings.TrimSpace(string(out)), err)
	}
	return run("chown", "-R", username+":www-data", dst)
}
