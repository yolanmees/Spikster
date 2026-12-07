package site

import (
	"context"
	"fmt"
	"os"
	"os/exec"
	"regexp"
	"strings"
	"time"
)

// The panel checks this list before sending a command. The daemon checks it
// again so a direct socket call cannot run arbitrary shell code in a PTY.
var ptyCommandPattern = regexp.MustCompile(`^(?:pwd|ls(?: -[alh]{1,3})?|php -v|php artisan (?:--version|list|cache:clear|config:clear|route:clear|view:clear|optimize:clear|optimize|migrate --force|queue:restart|schedule:run))$`)

var ptyPathPattern = regexp.MustCompile(`^/home/[a-z][a-z0-9_]{1,31}/[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$`)

const ptyTimeout = 30 * time.Second

// ValidatePTYCommand accepts only the small command set of the site terminal.
func ValidatePTYCommand(command string) error {
	if command == "" || len(command) > 200 || !ptyCommandPattern.MatchString(command) {
		return fmt.Errorf("command is not allowed in the site terminal")
	}
	return nil
}

// ValidatePTYPath accepts only folders below a site root. Parent segments
// would break out of the jail, so they are refused before the command runs.
func ValidatePTYPath(path string) error {
	if len(path) > 4096 || !ptyPathPattern.MatchString(path) {
		return fmt.Errorf("invalid terminal path %q", path)
	}
	for _, segment := range strings.Split(path, "/") {
		if segment == "." || segment == ".." {
			return fmt.Errorf("invalid terminal path %q", path)
		}
	}
	return nil
}

// buildPTYScript wraps the command in script(1) so the child gets a real
// pseudo terminal. Every value is escaped once per shell layer.
func buildPTYScript(username, path, command string) string {
	inner := fmt.Sprintf("cd %s && script -q -e -c %s /dev/null", shellEscape(path), shellEscape(command))
	return fmt.Sprintf("#!/bin/bash\nsu - %s -c %s\n", shellEscape(username), shellEscape(inner))
}

// normalizePTYOutput removes the carriage returns that a PTY adds to lines.
func normalizePTYOutput(output string) string {
	output = strings.ReplaceAll(output, "\r\n", "\n")
	output = strings.ReplaceAll(output, "\r", "")
	return strings.TrimSpace(output)
}

// RunPTYCommand runs one allowed command as the site user inside a pseudo
// terminal. The command is capped in time, and the panel caps the output.
func RunPTYCommand(username, path, command string) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}
	if err := ValidatePTYPath(path); err != nil {
		return "", err
	}
	if err := ValidatePTYCommand(command); err != nil {
		return "", err
	}

	tmpFile := fmt.Sprintf("/tmp/spikster_pty_%s_%d.sh", username, time.Now().UnixNano())
	if err := os.WriteFile(tmpFile, []byte(buildPTYScript(username, path, command)), 0700); err != nil {
		return "", fmt.Errorf("failed to write pty script: %w", err)
	}
	defer os.Remove(tmpFile)

	ctx, cancel := context.WithTimeout(context.Background(), ptyTimeout)
	defer cancel()

	cmd := exec.CommandContext(ctx, "/bin/bash", tmpFile)
	out, err := cmd.CombinedOutput()
	output := normalizePTYOutput(string(out))

	if ctx.Err() == context.DeadlineExceeded {
		return output, fmt.Errorf("terminal command timed out")
	}
	if err != nil {
		return output, fmt.Errorf("command failed: %w\noutput: %s", err, output)
	}
	return output, nil
}
