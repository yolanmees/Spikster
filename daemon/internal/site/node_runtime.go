package site

import (
	"fmt"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
)

// reNodeScript allows a plain file name in the site root. No path, spaces or
// shell characters are accepted.
var reNodeScript = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._-]{0,119}$`)

func validateNodeApp(username, action, script, rawPort string) (int, error) {
	if err := validateUsername(username); err != nil {
		return 0, err
	}

	switch action {
	case "start", "stop":
	default:
		return 0, fmt.Errorf("invalid node action")
	}

	if action == "start" && !reNodeScript.MatchString(script) {
		return 0, fmt.Errorf("invalid node script")
	}

	port, err := strconv.Atoi(rawPort)
	if err != nil || port <= 1024 || port >= 65535 {
		return 0, fmt.Errorf("invalid node port")
	}

	return port, nil
}

// NodeAppCommand builds a fixed PM2 command. The script is checked before it
// is quoted, and ExecCommand runs it as the site user without a separate
// shell string built from panel input.
func NodeAppCommand(username, action, script, rawPort string) (string, error) {
	port, err := validateNodeApp(username, action, script, rawPort)
	if err != nil {
		return "", err
	}

	root := filepath.Join("/home", username, "web")
	if action == "stop" {
		return fmt.Sprintf("cd %s && pm2 delete %s", shellEsc(root), shellEsc(username)), nil
	}

	return fmt.Sprintf("cd %s && pm2 start %s --name %s --port %d",
		shellEsc(root), shellEsc(script), shellEsc(username), port), nil
}

// RunNodeApp starts or stops the Node app of one site.
func RunNodeApp(username, action, script, rawPort string) (string, error) {
	command, err := NodeAppCommand(username, action, script, rawPort)
	if err != nil {
		return "", err
	}

	return ExecCommand(username, command)
}

// ScriptMatches returns true when a script name is safe for PM2.
func ScriptMatches(script string) bool {
	return reNodeScript.MatchString(script)
}

// HasShellCharacters reports whether a script contains shell metacharacters.
// Used by tests to document the old injection surface.
func HasShellCharacters(script string) bool {
	return strings.ContainsAny(script, ";&|`$(){}[]!<>#~'\"\n\r\\")
}
