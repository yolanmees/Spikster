package site

import (
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"
)

// ReleaseParams holds the checked input for one zero downtime release.
type ReleaseParams struct {
	Username     string
	RepoURL      string
	Branch       string
	PHP          string
	DeployKey    bool
	BuildCommand string
	PublishDir   string
}

// releaseDirPattern matches the fixed width names written by ActivateRelease.
var releaseDirPattern = regexp.MustCompile(`^release-[0-9]{8}-[0-9]{6}\.[0-9]{9}$`)

// releaseHome is the folder that holds every release and the current link.
func releaseHome(username string) string {
	return filepath.Join("/home", username, "releases")
}

// currentLink is the one path nginx uses. Swapping it with an atomic rename
// keeps the old files live until the new release is complete.
func currentLink(username string) string {
	return filepath.Join("/home", username, "current")
}

// validateReleaseParams checks every value before it reaches a shell or a path.
func validateReleaseParams(p ReleaseParams) error {
	if err := validateUsername(p.Username); err != nil {
		return err
	}
	if !safeRepoURL(p.RepoURL) || strings.ContainsAny(p.RepoURL, " \t\r\n;'&|<>`$()\\") {
		return fmt.Errorf("invalid repo URL %q", p.RepoURL)
	}
	if !safeBranchName(p.Branch) {
		return fmt.Errorf("invalid branch name %q", p.Branch)
	}
	if p.PHP != "" && !isAllowedPHP(p.PHP) {
		return fmt.Errorf("invalid PHP version %q", p.PHP)
	}
	if p.BuildCommand != "" {
		if err := validateBuildCommand(p.BuildCommand); err != nil {
			return err
		}
	}
	if p.PublishDir != "" {
		if _, err := normalizePublishDir(p.PublishDir); err != nil {
			return err
		}
	}
	return nil
}

// releaseCommand builds one plain shell command for the site user. Values are
// already checked by validateReleaseParams and path values are escaped here.
func releaseCommand(p ReleaseParams, releaseDir string) string {
	parts := []string{
		"git clone --branch " + shellEsc(p.Branch) + " " + shellEsc(p.RepoURL) + " " + shellEsc(releaseDir),
	}
	if p.BuildCommand != "" {
		parts = append(parts, "cd "+shellEsc(releaseDir)+" && "+p.BuildCommand)
	}
	return strings.Join(parts, " && ")
}

// releaseShell adds the site deploy key only to this git command. Without a
// key it returns the plain command.
func releaseShell(p ReleaseParams, command string) string {
	if !p.DeployKey {
		return command
	}
	private, _, err := deployKeyPaths(p.Username)
	if err != nil {
		return command
	}
	sshCommand := "ssh -i " + private + " -o IdentitiesOnly=yes -o BatchMode=yes"

	return "GIT_SSH_COMMAND=" + shellEsc(sshCommand) + " " + command
}

// activateSymlink points linkPath at releaseDir in one rename. The temporary
// link is fully built before the rename, so readers never see a missing path.
func activateSymlink(linkPath, releaseDir string) error {
	tmpLink := linkPath + ".next"
	if err := os.Remove(tmpLink); err != nil && !os.IsNotExist(err) {
		return fmt.Errorf("clear old link: %w", err)
	}
	if err := os.Symlink(releaseDir, tmpLink); err != nil {
		return fmt.Errorf("prepare current link: %w", err)
	}
	if err := os.Rename(tmpLink, linkPath); err != nil {
		os.Remove(tmpLink)

		return fmt.Errorf("activate release: %w", err)
	}

	return nil
}

// ActivateRelease builds a new release and swaps the current link in one
// rename. The old release stays live until the swap, so visitors never see a
// half built site. A failed build leaves the current link untouched.
func ActivateRelease(p ReleaseParams) (string, error) {
	if err := validateReleaseParams(p); err != nil {
		return "", err
	}

	home := releaseHome(p.Username)
	if err := os.MkdirAll(home, 0755); err != nil {
		return "", fmt.Errorf("release home: %w", err)
	}

	releaseDir := filepath.Join(home, "release-"+time.Now().UTC().Format("20060102-150405.000000000"))
	if out, err := runAsWithCommand(p.Username, releaseShell(p, releaseCommand(p, releaseDir))); err != nil {
		os.RemoveAll(releaseDir)

		return "", fmt.Errorf("build release: %s: %w", strings.TrimSpace(out), err)
	}

	if err := activateSymlink(currentLink(p.Username), releaseDir); err != nil {
		os.RemoveAll(releaseDir)

		return "", err
	}

	return releaseDir, nil
}

// previousRelease finds the build just before current. Names are fixed width
// timestamps, so sorting by name gives the build order.
func previousRelease(home, current string) (string, error) {
	entries, err := os.ReadDir(home)
	if err != nil {
		return "", fmt.Errorf("release home: %w", err)
	}

	var releases []string
	for _, entry := range entries {
		if entry.IsDir() && releaseDirPattern.MatchString(entry.Name()) {
			releases = append(releases, entry.Name())
		}
	}
	sort.Strings(releases)

	for i, name := range releases {
		if name == current && i > 0 {
			return filepath.Join(home, releases[i-1]), nil
		}
	}
	if len(releases) == 0 {
		return "", fmt.Errorf("no releases found")
	}

	return "", fmt.Errorf("no release before %q", current)
}

// validateReleaseDir keeps an explicit rollback inside the site release home.
func validateReleaseDir(home, dir string) (string, error) {
	clean := filepath.Clean(dir)
	if filepath.Dir(clean) != filepath.Clean(home) || !releaseDirPattern.MatchString(filepath.Base(clean)) {
		return "", fmt.Errorf("invalid release dir %q", dir)
	}

	return clean, nil
}

// RollbackRelease points the current link at the previous build, or at the
// given release dir. Nothing is deleted, so the old build stays available.
func RollbackRelease(username, releaseDir string) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}

	home := releaseHome(username)
	link := currentLink(username)
	current, err := os.Readlink(link)
	if err != nil {
		return "", fmt.Errorf("current release: %w", err)
	}

	if releaseDir == "" {
		releaseDir, err = previousRelease(home, filepath.Base(current))
		if err != nil {
			return "", err
		}
	} else {
		releaseDir, err = validateReleaseDir(home, releaseDir)
		if err != nil {
			return "", err
		}
	}

	info, err := os.Stat(releaseDir)
	if err != nil {
		return "", fmt.Errorf("release dir: %w", err)
	}
	if !info.IsDir() {
		return "", fmt.Errorf("release dir is not a folder")
	}

	if err := activateSymlink(link, releaseDir); err != nil {
		return "", err
	}

	return releaseDir, nil
}

// releaseNginxRoot is the document root rewrite for active releases. nginx
// follows the current symlink, so the config only needs to be written once.
func releaseNginxRoot(publishDir string) (string, error) {
	if strings.TrimSpace(publishDir) == "" {
		return "/current", nil
	}
	dir, err := normalizePublishDir(publishDir)
	if err != nil {
		return "", err
	}

	return "/current" + dir, nil
}

// SetReleaseRoot points the site vhost at the active release. A failed nginx
// check restores the old config and leaves the old release live.
func SetReleaseRoot(username, publishDir string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	root, err := releaseNginxRoot(publishDir)
	if err != nil {
		return err
	}

	available := "/etc/nginx/sites-available/" + username + ".conf"
	data, err := os.ReadFile(available)
	if err != nil {
		return err
	}

	updated, changed := applyDocumentRoot(string(data), username, root)
	if !changed {
		return nil
	}
	if err := os.WriteFile(available, []byte(updated), 0644); err != nil {
		return err
	}
	if err := run("nginx", "-t"); err != nil {
		os.WriteFile(available, data, 0644)

		return fmt.Errorf("nginx config test failed: %w", err)
	}

	return reloadService("nginx")
}
