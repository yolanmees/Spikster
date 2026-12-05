package site

import (
	"fmt"
	"path/filepath"
	"regexp"
	"strconv"
)

// reDotNetScript allows a plain dll file name in the site root. No path,
// spaces or shell characters are accepted.
var reDotNetScript = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._-]{0,119}$`)

func validateDotNetApp(username, action, script, rawPort string) (int, error) {
	if err := validateUsername(username); err != nil {
		return 0, err
	}

	switch action {
	case "start", "stop":
	default:
		return 0, fmt.Errorf("invalid dotnet action")
	}

	if action == "start" && !reDotNetScript.MatchString(script) {
		return 0, fmt.Errorf("invalid dotnet script")
	}

	port, err := strconv.Atoi(rawPort)
	if err != nil || port <= 1024 || port >= 65535 {
		return 0, fmt.Errorf("invalid dotnet port")
	}

	return port, nil
}

// DotNetAppCommand builds a fixed command. The dll name is checked before
// it is quoted, so panel input never reaches a shell as free text. Start runs
// the dll with dotnet and binds it to the port saved for the site. Stop
// removes the supervisor program and reloads supervisor.
func DotNetAppCommand(username, action, script, rawPort string) (string, error) {
	port, err := validateDotNetApp(username, action, script, rawPort)
	if err != nil {
		return "", err
	}

	root := filepath.Join("/home", username, "web")
	program := "spikster_" + username
	if action == "stop" {
		return fmt.Sprintf("supervisorctl remove %s", shellEsc(program)), nil
	}

	return fmt.Sprintf("cd %s && dotnet %s --urls %s",
		shellEsc(root), shellEsc(script), shellEsc("http://127.0.0.1:"+strconv.Itoa(port))), nil
}

// RunDotNetApp starts or stops the .NET app of one site.
func RunDotNetApp(username, action, script, rawPort string) (string, error) {
	command, err := DotNetAppCommand(username, action, script, rawPort)
	if err != nil {
		return "", err
	}

	return ExecCommand(username, command)
}

// ScriptMatchesDotNet returns true when a script name is safe for the app command.
func ScriptMatchesDotNet(script string) bool {
	return reDotNetScript.MatchString(script)
}
