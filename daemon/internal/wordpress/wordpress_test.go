package wordpress

import (
	"strings"
	"testing"
)

func TestValidateCommandRejectsUnsafeInput(t *testing.T) {
	for _, command := range []string{
		"plugin list; id",
		"shell",
		"plugin list --name='bad'",
		"",
	} {
		if err := validateCommand(command); err == nil {
			t.Errorf("validateCommand(%q) = nil, want rejection", command)
		}
	}

	for _, command := range []string{"plugin list", "core status", "theme list --format=json"} {
		if err := validateCommand(command); err != nil {
			t.Errorf("validateCommand(%q) = %v, want nil", command, err)
		}
	}
}

func TestExecReadOnlyRejectsWriteActions(t *testing.T) {
	for _, command := range []string{"plugin delete akismet", "db reset --yes", "option update home"} {
		_, err := ExecReadOnly("webuser", "/home/webuser/site", command)
		if err == nil || !strings.Contains(err.Error(), "WP-CLI read action") {
			t.Errorf("ExecReadOnly(%q) error = %v, want read action rejection", command, err)
		}
	}
}

func TestValidateUsernameAndPath(t *testing.T) {
	if err := validateUsername("webuser"); err != nil {
		t.Errorf("validateUsername(webuser) = %v, want nil", err)
	}
	for _, username := range []string{"", "bad;user", "../root", "user name"} {
		if err := validateUsername(username); err == nil || !strings.Contains(err.Error(), "WP-CLI username") {
			t.Errorf("validateUsername(%q) error = %v, want WP-CLI username rejection", username, err)
		}
	}

	if err := validatePath("/home/webuser/site"); err != nil {
		t.Errorf("validatePath(site) = %v, want nil", err)
	}
	for _, path := range []string{"/", "/home", "/etc/passwd", "/tmp/site"} {
		if err := validatePath(path); err == nil || !strings.Contains(err.Error(), "WP-CLI path") {
			t.Errorf("validatePath(%q) error = %v, want WP-CLI path rejection", path, err)
		}
	}
}
