package site

import (
	"strings"
	"testing"
)

func TestDotNetAppCommandUsesValidatedValues(t *testing.T) {
	start, err := DotNetAppCommand("webuser", "start", "app.dll", "5100")
	if err != nil {
		t.Fatalf("start error = %v", err)
	}
	wantStart := "cd '/home/webuser/web' && dotnet 'app.dll' --urls 'http://127.0.0.1:5100'"
	if start != wantStart {
		t.Errorf("start = %q, want %q", start, wantStart)
	}

	stop, err := DotNetAppCommand("webuser", "stop", "", "5100")
	if err != nil {
		t.Fatalf("stop error = %v", err)
	}
	wantStop := "supervisorctl remove 'spikster_webuser'"
	if stop != wantStop {
		t.Errorf("stop = %q, want %q", stop, wantStop)
	}
}

func TestDotNetAppCommandRejectsBadInput(t *testing.T) {
	tests := []struct {
		name   string
		user   string
		action string
		script string
		port   string
		want   string
	}{
		{"username", "bad;user", "start", "app.dll", "5080", "invalid username"},
		{"action", "webuser", "restart", "app.dll", "5080", "invalid dotnet action"},
		{"empty script", "webuser", "start", "", "5080", "invalid dotnet script"},
		{"script path", "webuser", "start", "../app.dll", "5080", "invalid dotnet script"},
		{"script quote", "webuser", "start", "app.dll'; id; #", "5080", "invalid dotnet script"},
		{"script newline", "webuser", "start", "app.dll\nid", "5080", "invalid dotnet script"},
		{"port low", "webuser", "start", "app.dll", "80", "invalid dotnet port"},
		{"port text", "webuser", "start", "app.dll", "cs", "invalid dotnet port"},
	}
	for _, tt := range tests {
		_, err := DotNetAppCommand(tt.user, tt.action, tt.script, tt.port)
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestScriptMatchesDotNetRejectsShellInput(t *testing.T) {
	for _, script := range []string{"app.dll", "web.dll", "server-2.dll"} {
		if !ScriptMatchesDotNet(script) {
			t.Errorf("ScriptMatchesDotNet(%q) = false, want true", script)
		}
	}
	for _, script := range []string{"app.dll; id", "app.d'll", "../app.dll", "app.dll\nrm -rf /", "bin/app.dll"} {
		if ScriptMatchesDotNet(script) {
			t.Errorf("ScriptMatchesDotNet(%q) = true, want false", script)
		}
	}
}
