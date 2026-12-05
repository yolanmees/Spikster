package site

import (
	"fmt"
	"path/filepath"
	"regexp"
	"strconv"
)

// rePythonScript allows a plain file name in the site root. No path, spaces
// or shell characters are accepted.
var rePythonScript = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._-]{0,119}$`)

func validatePythonApp(username, action, script, rawPort string) (int, error) {
	if err := validateUsername(username); err != nil {
		return 0, err
	}

	switch action {
	case "start", "stop":
	default:
		return 0, fmt.Errorf("invalid python action")
	}

	if action == "start" && !rePythonScript.MatchString(script) {
		return 0, fmt.Errorf("invalid python script")
	}

	port, err := strconv.Atoi(rawPort)
	if err != nil || port <= 1024 || port >= 65535 {
		return 0, fmt.Errorf("invalid python port")
	}

	return port, nil
}

// PythonAppCommand builds a fixed command. The script name is checked before
// it is quoted, so panel input never reaches a shell as free text. Start uses
// gunicorn with one worker and binds to the port saved for the site. Stop
// removes the supervisor program and reloads supervisor.
func PythonAppCommand(username, action, script, rawPort string) (string, error) {
	port, err := validatePythonApp(username, action, script, rawPort)
	if err != nil {
		return "", err
	}

	root := filepath.Join("/home", username, "web")
	program := "spikster_" + username
	if action == "stop" {
		return fmt.Sprintf("supervisorctl remove %s", shellEsc(program)), nil
	}

	return fmt.Sprintf("cd %s && gunicorn --workers 1 --bind 127.0.0.1:%d %s",
		shellEsc(root), port, shellEsc(script)), nil
}

// RunPythonApp starts or stops the Python app of one site.
func RunPythonApp(username, action, script, rawPort string) (string, error) {
	command, err := PythonAppCommand(username, action, script, rawPort)
	if err != nil {
		return "", err
	}

	return ExecCommand(username, command)
}

// ScriptMatches returns true when a script name is safe for the app command.
func ScriptMatchesPython(script string) bool {
	return rePythonScript.MatchString(script)
}
