package site

import (
	"fmt"
	"os"
	"path/filepath"
	"strconv"
	"strings"
)

// PrPreviewParams holds the checked input for one pull request preview.
type PrPreviewParams struct {
	Username     string
	PullRequest  int
	RepoURL      string
	Branch       string
	PHP          string
	DeployKey    bool
	BuildCommand string
	PublishDir   string
	Port         int
}

// prPreviewPortBase is added to the PR number to get a dedicated port.
const prPreviewPortBase = 8200

const prPreviewPortMin = prPreviewPortBase + 1

// validatePrPreviewNumber keeps the PR number small enough for a folder name
// and a port calculation. Zero and negative values are never valid.
func validatePrPreviewNumber(pr int) error {
	if pr < 1 || pr > 99 {
		return fmt.Errorf("invalid pull request number %d", pr)
	}
	return nil
}

// validatePrPreviewPort keeps the port clear of the normal preview range.
func validatePrPreviewPort(port int) error {
	if port < prPreviewPortMin || port > 65535 {
		return fmt.Errorf("invalid preview port %d: must be %d to 65535", port, prPreviewPortMin)
	}
	return nil
}

func prPreviewPaths(username string, pr int) (string, string) {
	base := fmt.Sprintf("spikster-pr-%s-%d", username, pr)
	return "/etc/nginx/sites-available/" + base + ".conf", "/etc/nginx/sites-enabled/" + base + ".conf"
}

func prPreviewDir(username string, pr int) string {
	return filepath.Join("/home", username, "previews", fmt.Sprintf("pr-%d", pr))
}

// prPreviewVhost serves one PR build on its own http port. It never touches
// the live site vhost or DNS.
func prPreviewVhost(s Site, pr int, port int, webRoot string) string {
	return fmt.Sprintf(`server {
    listen %d;
    listen [::]:%d;
    server_tokens off;
    server_name _;
    root %s;
    access_log /home/%s/log/pr-%d-access.log;
    error_log /home/%s/log/pr-%d-error.log;
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php%s-fpm-%s.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
`, port, port, webRoot, s.Username, pr, s.Username, pr, s.PHP, s.Username)
}

// validatePrPreviewParams checks every value before it reaches a shell or a path.
func validatePrPreviewParams(p PrPreviewParams) error {
	if err := validateUsername(p.Username); err != nil {
		return err
	}
	if err := validatePrPreviewNumber(p.PullRequest); err != nil {
		return err
	}
	if err := validatePrPreviewPort(p.Port); err != nil {
		return err
	}
	release := ReleaseParams{
		Username:     p.Username,
		RepoURL:      p.RepoURL,
		Branch:       p.Branch,
		PHP:          p.PHP,
		DeployKey:    p.DeployKey,
		BuildCommand: p.BuildCommand,
		PublishDir:   p.PublishDir,
	}
	return validateReleaseParams(release)
}

// prPreviewWebRoot returns the document root of the PR build.
func prPreviewWebRoot(p PrPreviewParams) (string, error) {
	dir := prPreviewDir(p.Username, p.PullRequest)
	if strings.TrimSpace(p.PublishDir) == "" {
		return dir, nil
	}
	root, err := normalizePublishDir(p.PublishDir)
	if err != nil {
		return "", err
	}
	return filepath.Join(dir, strings.TrimPrefix(root, "/")), nil
}

// CreatePrPreview builds one PR and writes its vhost. A failed nginx check
// removes the new vhost and build, so no other preview is disturbed.
func CreatePrPreview(p PrPreviewParams) (string, error) {
	if err := validatePrPreviewParams(p); err != nil {
		return "", err
	}
	webRoot, err := prPreviewWebRoot(p)
	if err != nil {
		return "", err
	}

	dir := prPreviewDir(p.Username, p.PullRequest)
	available, enabled := prPreviewPaths(p.Username, p.PullRequest)
	old, hadFile := os.ReadFile(available)
	_, wasEnabled := os.Lstat(enabled)

	release := ReleaseParams{
		Username:     p.Username,
		RepoURL:      p.RepoURL,
		Branch:       p.Branch,
		PHP:          p.PHP,
		DeployKey:    p.DeployKey,
		BuildCommand: p.BuildCommand,
	}
	if out, err := runAsWithCommand(p.Username, releaseShell(release, releaseCommand(release, dir))); err != nil {
		return "", fmt.Errorf("build preview: %s: %w", strings.TrimSpace(out), err)
	}

	s := Site{Username: p.Username, PHP: p.PHP}
	if err := os.WriteFile(available, []byte(prPreviewVhost(s, p.PullRequest, p.Port, webRoot)), 0644); err != nil {
		os.RemoveAll(dir)
		return "", err
	}
	os.Remove(enabled)
	if err := os.Symlink(available, enabled); err != nil {
		os.Remove(available)
		os.RemoveAll(dir)
		return "", err
	}
	if err := run("nginx", "-t"); err != nil {
		os.Remove(enabled)
		if hadFile == nil {
			os.WriteFile(available, old, 0644)
		} else {
			os.Remove(available)
		}
		if wasEnabled == nil {
			os.Symlink(available, enabled)
		}
		os.RemoveAll(dir)
		return "", fmt.Errorf("nginx config test failed: %w", err)
	}
	if err := reloadService("nginx"); err != nil {
		return "", err
	}

	return webRoot, nil
}

// RemovePrPreview turns off one PR preview and deletes its build.
func RemovePrPreview(username string, pr int) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := validatePrPreviewNumber(pr); err != nil {
		return err
	}

	available, enabled := prPreviewPaths(username, pr)
	os.Remove(enabled)
	os.Remove(available)
	if err := os.RemoveAll(prPreviewDir(username, pr)); err != nil {
		return err
	}

	return reloadService("nginx")
}

// ParsePrPreviewNumber reads a PR number from a socket parameter.
func ParsePrPreviewNumber(value string) (int, error) {
	pr, err := strconv.Atoi(value)
	if err != nil {
		return 0, fmt.Errorf("invalid pull request number")
	}
	if err := validatePrPreviewNumber(pr); err != nil {
		return 0, err
	}
	return pr, nil
}
