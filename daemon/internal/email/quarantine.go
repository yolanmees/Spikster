package email

import (
	"encoding/json"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"
)

// QuarantineDir returns the directory holding quarantined spam messages.
// The location can be changed for test hosts with SPIKSTER_QUARANTINE_DIR.
func QuarantineDir() string {
	if dir := strings.TrimSpace(os.Getenv("SPIKSTER_QUARANTINE_DIR")); dir != "" {
		return filepath.Clean(dir)
	}
	return "/var/spool/amavisd/quarantine"
}

// ValidQuarantineID reports whether a name is a safe quarantine file name.
var quarantineID = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$`)

func ValidQuarantineID(id string) bool {
	return quarantineID.MatchString(id) && id != "." && id != ".." && !strings.Contains(id, "..")
}

// QuarantineItem is one quarantined message shown in the panel.
type QuarantineItem struct {
	ID      string `json:"id"`
	Sender  string `json:"sender"`
	Subject string `json:"subject"`
	Reason  string `json:"reason"`
	Score   string `json:"score"`
	Created string `json:"created"`
	Size    int64  `json:"size"`
}

// QuarantineList reads quarantined messages for a domain. The filter is a
// plain lowercase match on sender, subject or reason and never reaches a shell.
func QuarantineList(domain, filter string) (string, error) {
	if err := validateDomain(domain); err != nil {
		return "", err
	}
	dir := QuarantineDir()
	entries, err := os.ReadDir(dir)
	if err != nil {
		if os.IsNotExist(err) {
			return "[]", nil
		}
		return "", fmt.Errorf("read quarantine: %w", err)
	}

	needle := strings.ToLower(strings.TrimSpace(filter))
	if len(needle) > 128 {
		needle = needle[:128]
	}

	items := []QuarantineItem{}
	for _, entry := range entries {
		if entry.IsDir() || !ValidQuarantineID(entry.Name()) {
			continue
		}
		info, err := entry.Info()
		if err != nil || !strings.HasSuffix(strings.ToLower(entry.Name()), ".eml") {
			continue
		}
		item := QuarantineItem{
			ID:      entry.Name(),
			Size:    info.Size(),
			Created: info.ModTime().UTC().Format(time.RFC3339),
		}
		data, err := os.ReadFile(filepath.Join(dir, entry.Name()))
		if err == nil {
			item.Sender, item.Subject, item.Reason, item.Score = parseQuarantineHeaders(string(data))
		}
		if domain != "" && !strings.Contains(strings.ToLower(item.Sender), "@"+strings.ToLower(domain)) &&
			!strings.Contains(strings.ToLower(item.Subject), strings.ToLower(domain)) {
			continue
		}
		if needle != "" && !strings.Contains(strings.ToLower(item.Sender), needle) &&
			!strings.Contains(strings.ToLower(item.Subject), needle) &&
			!strings.Contains(strings.ToLower(item.Reason), needle) {
			continue
		}
		items = append(items, item)
	}

	sort.Slice(items, func(i, j int) bool { return items[i].Created > items[j].Created })
	encoded, err := json.Marshal(items)
	if err != nil {
		return "", err
	}
	return string(encoded), nil
}

// parseQuarantineHeaders pulls display fields from the message headers.
func parseQuarantineHeaders(raw string) (sender, subject, reason, score string) {
	for _, line := range strings.Split(raw, "\n") {
		line = strings.TrimRight(line, "\r")
		if line == "" {
			break
		}
		lower := strings.ToLower(line)
		switch {
		case strings.HasPrefix(lower, "from:") && sender == "":
			sender = strings.TrimSpace(line[len("from:"):])
		case strings.HasPrefix(lower, "subject:") && subject == "":
			subject = strings.TrimSpace(line[len("subject:"):])
		case strings.HasPrefix(lower, "x-spam-report:") && reason == "":
			reason = strings.TrimSpace(line[len("x-spam-report:"):])
		case strings.HasPrefix(lower, "x-spam-score:") && score == "":
			score = strings.TrimSpace(line[len("x-spam-score:"):])
		}
	}
	if len(sender) > 200 {
		sender = sender[:200]
	}
	if len(subject) > 300 {
		subject = subject[:300]
	}
	if len(reason) > 300 {
		reason = reason[:300]
	}
	return sender, subject, reason, score
}

// quarantinePath resolves a validated ID inside the quarantine directory.
func quarantinePath(id string) (string, error) {
	if !ValidQuarantineID(id) {
		return "", fmt.Errorf("invalid quarantine ID")
	}
	return filepath.Join(QuarantineDir(), id), nil
}

// QuarantineRelease delivers a quarantined message back to its recipients.
// The file is only removed after sendmail accepts it, so a failed delivery
// keeps the message available in the quarantine list.
func QuarantineRelease(id string) error {
	path, err := quarantinePath(id)
	if err != nil {
		return err
	}
	data, err := os.ReadFile(path)
	if err != nil {
		return fmt.Errorf("read quarantine message: %w", err)
	}
	cmd := exec.Command("sendmail", "-t")
	cmd.Stdin = strings.NewReader(string(data))
	if out, err := cmd.CombinedOutput(); err != nil {
		return fmt.Errorf("release message: %s: %w", strings.TrimSpace(string(out)), err)
	}
	return os.Remove(path)
}

// QuarantineDelete removes a quarantined message without delivering it.
func QuarantineDelete(id string) error {
	path, err := quarantinePath(id)
	if err != nil {
		return err
	}
	if err := os.Remove(path); err != nil {
		return fmt.Errorf("delete quarantine message: %w", err)
	}
	return nil
}

// QuarantineView returns the raw message so an operator can inspect it.
func QuarantineView(id string) (string, error) {
	path, err := quarantinePath(id)
	if err != nil {
		return "", err
	}
	data, err := os.ReadFile(path)
	if err != nil {
		return "", fmt.Errorf("read quarantine message: %w", err)
	}
	return string(data), nil
}
