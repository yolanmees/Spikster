package site

import (
	"strings"
	"testing"
)

func TestValidatePTYCommandAllowsPanelCommands(t *testing.T) {
	for _, command := range []string{
		"pwd",
		"ls -la",
		"php -v",
		"php artisan --version",
		"php artisan cache:clear",
		"php artisan migrate --force",
		"php artisan queue:restart",
	} {
		if err := ValidatePTYCommand(command); err != nil {
			t.Errorf("ValidatePTYCommand(%q) error = %v, want nil", command, err)
		}
	}
}

func TestValidatePTYCommandRejectsShellInput(t *testing.T) {
	for _, command := range []string{
		"",
		"pwd; id",
		"ls -la /etc",
		"cat /etc/passwd",
		"php artisan tinker",
		"php -v && rm -rf /",
		strings.Repeat("a", 201),
	} {
		if err := ValidatePTYCommand(command); err == nil {
			t.Errorf("ValidatePTYCommand(%q) error = nil, want rejection", command)
		}
	}
}

func TestValidatePTYPathKeepsCommandsInsideTheSite(t *testing.T) {
	for _, path := range []string{
		"/home/webuser/example.com",
		"/home/webuser/example.com/storage/logs",
	} {
		if err := ValidatePTYPath(path); err != nil {
			t.Errorf("ValidatePTYPath(%q) error = %v, want nil", path, err)
		}
	}
	for _, path := range []string{
		"/etc",
		"/home/webuser",
		"/home/bad;user/example.com",
		"/home/webuser/example.com/../..",
		"/home/webuser/example.com/.'; id #",
	} {
		if err := ValidatePTYPath(path); err == nil {
			t.Errorf("ValidatePTYPath(%q) error = nil, want rejection", path)
		}
	}
}

func TestBuildPTYScriptUsesAPseudoTerminal(t *testing.T) {
	script := buildPTYScript("webuser", "/home/webuser/example.com", "pwd")

	if !strings.Contains(script, "su - 'webuser' -c") {
		t.Errorf("script does not run as the site user: %s", script)
	}
	if !strings.Contains(script, "script -q -e -c") || !strings.Contains(script, "/dev/null") {
		t.Errorf("script does not allocate a pseudo terminal: %s", script)
	}
	if !strings.Contains(script, `cd '\''/home/webuser/example.com'\''`) {
		t.Errorf("script does not enter the site folder: %s", script)
	}
	if strings.Contains(script, "pwd 2>&1") {
		t.Errorf("script adds an extra shell wrapper: %s", script)
	}
}

func TestBuildPTYScriptEscapesEachShellLayer(t *testing.T) {
	script := buildPTYScript("webuser", "/home/webuser/example.com", "php artisan cache:clear")

	if !strings.Contains(script, `cd '\''/home/webuser/example.com'\'' && script`) {
		t.Errorf("inner shell values are not escaped: %s", script)
	}
}

func TestNormalizePTYOutputRemovesCarriageReturns(t *testing.T) {
	if got := normalizePTYOutput("one\r\ntwo\r\n"); got != "one\ntwo" {
		t.Errorf("normalizePTYOutput = %q, want %q", got, "one\ntwo")
	}
}
