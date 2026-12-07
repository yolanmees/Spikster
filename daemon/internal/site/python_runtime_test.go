package site

import (
	"strings"
	"testing"
)

func TestPythonAppCommandUsesValidatedValues(t *testing.T) {
	start, err := PythonAppCommand("webuser", "start", "app.py", "8100")
	if err != nil {
		t.Fatalf("start error = %v", err)
	}
	wantStart := "cd '/home/webuser/web' && gunicorn --workers 1 --bind 127.0.0.1:8100 'app.py'"
	if start != wantStart {
		t.Errorf("start = %q, want %q", start, wantStart)
	}

	stop, err := PythonAppCommand("webuser", "stop", "", "8100")
	if err != nil {
		t.Fatalf("stop error = %v", err)
	}
	wantStop := "supervisorctl remove 'spikster_webuser'"
	if stop != wantStop {
		t.Errorf("stop = %q, want %q", stop, wantStop)
	}
}

func TestPythonAppCommandRejectsBadInput(t *testing.T) {
	tests := []struct {
		name   string
		user   string
		action string
		script string
		port   string
		want   string
	}{
		{"username", "bad;user", "start", "app.py", "8000", "invalid username"},
		{"action", "webuser", "restart", "app.py", "8000", "invalid python action"},
		{"empty script", "webuser", "start", "", "8000", "invalid python script"},
		{"script path", "webuser", "start", "../app.py", "8000", "invalid python script"},
		{"script quote", "webuser", "start", "app'; id; #", "8000", "invalid python script"},
		{"script newline", "webuser", "start", "app.py\nid", "8000", "invalid python script"},
		{"port low", "webuser", "start", "app.py", "80", "invalid python port"},
		{"port text", "webuser", "start", "app.py", "py", "invalid python port"},
	}
	for _, tt := range tests {
		_, err := PythonAppCommand(tt.user, tt.action, tt.script, tt.port)
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestScriptMatchesPythonRejectsShellInput(t *testing.T) {
	for _, script := range []string{"app.py", "server.py", "app-2.pyc"} {
		if !ScriptMatchesPython(script) {
			t.Errorf("ScriptMatchesPython(%q) = false, want true", script)
		}
	}
	for _, script := range []string{"app.py; id", "app'py", "../app.py", "app.py\nrm -rf /", "bin/app.py"} {
		if ScriptMatchesPython(script) {
			t.Errorf("ScriptMatchesPython(%q) = true, want false", script)
		}
	}
}
