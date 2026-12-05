package site

import (
	"fmt"
	"path/filepath"
	"regexp"
	"strconv"
)

// reRubyScript allows a plain rackup file name in the site root. No path,
// spaces or shell characters are accepted.
var reRubyScript = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._-]{0,119}$`)

func validateRubyApp(username, action, script, rawPort string) (int, error) {
	if err := validateUsername(username); err != nil {
		return 0, err
	}

	switch action {
	case "start", "stop":
	default:
		return 0, fmt.Errorf("invalid ruby action")
	}

	if action == "start" && !reRubyScript.MatchString(script) {
		return 0, fmt.Errorf("invalid ruby script")
	}

	port, err := strconv.Atoi(rawPort)
	if err != nil || port <= 1024 || port >= 65535 {
		return 0, fmt.Errorf("invalid ruby port")
	}

	return port, nil
}

// RubyAppCommand builds a fixed command. The script name is checked before
// it is quoted, so panel input never reaches a shell as free text. Start uses
// Puma with the rackup file and binds to the port saved for the site. Stop
// removes the supervisor program and reloads supervisor.
func RubyAppCommand(username, action, script, rawPort string) (string, error) {
	port, err := validateRubyApp(username, action, script, rawPort)
	if err != nil {
		return "", err
	}

	root := filepath.Join("/home", username, "web")
	program := "spikster_" + username
	if action == "stop" {
		return fmt.Sprintf("supervisorctl remove %s", shellEsc(program)), nil
	}

	return fmt.Sprintf("cd %s && puma -b %s %s",
		shellEsc(root), shellEsc("tcp://127.0.0.1:"+strconv.Itoa(port)), shellEsc(script)), nil
}

// RunRubyApp starts or stops the Ruby app of one site.
func RunRubyApp(username, action, script, rawPort string) (string, error) {
	command, err := RubyAppCommand(username, action, script, rawPort)
	if err != nil {
		return "", err
	}

	return ExecCommand(username, command)
}

// ScriptMatchesRuby returns true when a script name is safe for the app command.
func ScriptMatchesRuby(script string) bool {
	return reRubyScript.MatchString(script)
}
