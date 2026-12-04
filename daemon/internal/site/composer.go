package site

import (
	"fmt"
	"path/filepath"
)

// composerCommand builds the command for a fixed Composer action. The action
// is never passed through from the panel as free text, so no shell input can
// be injected here.
func composerCommand(username, action string) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}

	switch action {
	case "install", "update":
	default:
		return "", fmt.Errorf("invalid composer action")
	}

	root := filepath.Join("/home", username, "web")
	return fmt.Sprintf("cd %s && composer %s --no-interaction --no-progress 2>&1", shellEsc(root), action), nil
}

// RunComposer runs install or update as the site user in the site root.
func RunComposer(username, action string) (string, error) {
	command, err := composerCommand(username, action)
	if err != nil {
		return "", err
	}

	return ExecCommand(username, command)
}
