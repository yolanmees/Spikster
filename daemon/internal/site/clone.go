package site

import (
	"errors"
	"fmt"
	"io"
	"io/fs"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
)

// CloneRequest describes a copy of an existing site into an already
// provisioned target site. The target user, directories, nginx config and
// empty database are created by site.Create before this runs.
type CloneRequest struct {
	SourceUsername string
	SourceDBName   string
	SourceBasepath string
	Target         Site
}

// Validate checks every user-controlled value before any file or SQL work.
func (r CloneRequest) Validate() error {
	if !reUsername.MatchString(r.SourceUsername) {
		return fmt.Errorf("invalid username %q: must be 2-32 chars, lowercase, start with letter, only [a-z0-9_]", r.SourceUsername)
	}
	if !reDBName.MatchString(r.SourceDBName) {
		return fmt.Errorf("invalid db name %q: must be 2-64 chars, start with letter, only [a-zA-Z0-9_]", r.SourceDBName)
	}
	if err := ValidateSite(r.Target); err != nil {
		return err
	}
	if r.SourceUsername == r.Target.Username {
		return fmt.Errorf("clone target username must differ from source")
	}
	if r.SourceDBName == r.Target.DBName {
		return fmt.Errorf("clone target database must differ from source")
	}
	if _, err := webRootFor(r.SourceUsername, r.SourceBasepath); err != nil {
		return fmt.Errorf("invalid source basepath: %w", err)
	}
	if _, err := webRootFor(r.Target.Username, r.Target.Basepath); err != nil {
		return fmt.Errorf("invalid target basepath: %w", err)
	}
	return nil
}

// webRootFor resolves a site web root and rejects paths that escape the user home.
func webRootFor(username, basepath string) (string, error) {
	if strings.ContainsRune(basepath, 0) {
		return "", fmt.Errorf("basepath contains a null byte")
	}
	clean := strings.TrimPrefix(basepath, "/")
	if clean == "" {
		clean = "."
	}
	clean = filepath.Clean(clean)
	if clean == ".." || strings.HasPrefix(clean, ".."+string(os.PathSeparator)) || filepath.IsAbs(clean) {
		return "", fmt.Errorf("basepath %q escapes the site root", basepath)
	}
	return filepath.Join("/home", username, "web", clean), nil
}

// Clone copies web files and the database of a source site into a new site.
func Clone(r CloneRequest) error {
	if err := r.Validate(); err != nil {
		return err
	}

	sourceRoot, _ := webRootFor(r.SourceUsername, r.SourceBasepath)
	targetRoot, _ := webRootFor(r.Target.Username, r.Target.Basepath)

	if err := removeWelcomePage(targetRoot); err != nil {
		return fmt.Errorf("remove welcome page: %w", err)
	}
	if err := copyTree(sourceRoot, targetRoot); err != nil {
		return fmt.Errorf("copy files: %w", err)
	}
	if err := run("chown", "-R", r.Target.Username+":www-data", "/home/"+r.Target.Username); err != nil {
		return fmt.Errorf("set permissions: %w", err)
	}
	if err := copyDatabase(r.Target.DBRoot, r.SourceDBName, r.Target.DBName); err != nil {
		return fmt.Errorf("copy database: %w", err)
	}
	return nil
}

// removeWelcomePage drops the placeholder page of a freshly created site.
// A real index.php from the source is left alone and copied over afterwards.
func removeWelcomePage(root string) error {
	path := filepath.Join(root, "index.php")
	data, err := os.ReadFile(path)
	if errors.Is(err, os.ErrNotExist) {
		return nil
	}
	if err != nil {
		return err
	}
	if string(data) == welcomeHTML {
		return os.Remove(path)
	}
	return nil
}

// copyTree copies files, directories and symlinks from src to dst.
func copyTree(src, dst string) error {
	info, err := os.Stat(src)
	if err != nil {
		return fmt.Errorf("source web root: %w", err)
	}
	if !info.IsDir() {
		return fmt.Errorf("source web root is not a directory")
	}
	if err := os.MkdirAll(dst, 0755); err != nil {
		return err
	}

	return filepath.WalkDir(src, func(path string, entry fs.DirEntry, walkErr error) error {
		if walkErr != nil {
			return walkErr
		}
		rel, err := filepath.Rel(src, path)
		if err != nil {
			return err
		}
		if rel == "." {
			return nil
		}
		target := filepath.Join(dst, rel)
		if !strings.HasPrefix(target, dst+string(os.PathSeparator)) {
			return fmt.Errorf("unsafe clone path: %q", rel)
		}

		if entry.IsDir() {
			mode := fs.FileMode(0755)
			if info, err := entry.Info(); err == nil {
				mode = info.Mode().Perm()
			}
			return os.MkdirAll(target, mode)
		}
		if entry.Type()&os.ModeSymlink != 0 {
			link, err := os.Readlink(path)
			if err != nil {
				return err
			}
			os.Remove(target)
			return os.Symlink(link, target)
		}
		return copyFile(path, target, entry)
	})
}

func copyFile(src, dst string, entry fs.DirEntry) error {
	info, err := entry.Info()
	if err != nil {
		return err
	}
	in, err := os.Open(src)
	if err != nil {
		return err
	}
	defer in.Close()
	out, err := os.OpenFile(dst, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, info.Mode().Perm())
	if err != nil {
		return err
	}
	if _, err := io.Copy(out, in); err != nil {
		out.Close()
		return err
	}
	return out.Close()
}

// copyDatabase dumps the source database and imports it into the target.
// Credentials go through a temporary file, never through process arguments.
func copyDatabase(rootPass, sourceDB, targetDB string) error {
	if strings.ContainsAny(rootPass, "\n\r\x00") {
		return fmt.Errorf("invalid db root password")
	}
	if !reDBName.MatchString(sourceDB) || !reDBName.MatchString(targetDB) {
		return fmt.Errorf("invalid db name in database copy")
	}

	tmp, err := os.CreateTemp("", "spikster-clone-*.cnf")
	if err != nil {
		return err
	}
	defer os.Remove(tmp.Name())
	if err := tmp.Chmod(0600); err != nil {
		tmp.Close()
		return err
	}
	if _, err := fmt.Fprintf(tmp, "[client]\nuser=root\npassword=%s\n", rootPass); err != nil {
		tmp.Close()
		return err
	}
	if err := tmp.Close(); err != nil {
		return err
	}

	cnf := "--defaults-extra-file=" + tmp.Name()
	dump := exec.Command("mysqldump", cnf, "--single-transaction", "--quick", sourceDB)
	mysql := exec.Command("mysql", cnf, targetDB)

	pipe, err := dump.StdoutPipe()
	if err != nil {
		return err
	}
	mysql.Stdin = pipe
	if err := mysql.Start(); err != nil {
		return err
	}
	if err := dump.Run(); err != nil {
		mysql.Wait()
		return fmt.Errorf("mysqldump: %w", err)
	}
	if err := mysql.Wait(); err != nil {
		return fmt.Errorf("mysql import: %w", err)
	}
	return nil
}
