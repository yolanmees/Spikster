package site

import (
	"strings"
	"testing"
)

func TestNodeAppCommandUsesValidatedValues(t *testing.T) {
	start, err := NodeAppCommand("webuser", "start", "app.js", "3100")
	if err != nil {
		t.Fatalf("start error = %v", err)
	}
	wantStart := "cd '/home/webuser/web' && pm2 start 'app.js' --name 'webuser' --port 3100"
	if start != wantStart {
		t.Errorf("start = %q, want %q", start, wantStart)
	}

	stop, err := NodeAppCommand("webuser", "stop", "", "3100")
	if err != nil {
		t.Fatalf("stop error = %v", err)
	}
	wantStop := "cd '/home/webuser/web' && pm2 delete 'webuser'"
	if stop != wantStop {
		t.Errorf("stop = %q, want %q", stop, wantStop)
	}
}

func TestNodeAppCommandRejectsBadInput(t *testing.T) {
	tests := []struct {
		name   string
		user   string
		action string
		script string
		port   string
		want   string
	}{
		{"username", "bad;user", "start", "app.js", "3000", "invalid username"},
		{"action", "webuser", "restart", "app.js", "3000", "invalid node action"},
		{"empty script", "webuser", "start", "", "3000", "invalid node script"},
		{"script path", "webuser", "start", "../app.js", "3000", "invalid node script"},
		{"script quote", "webuser", "start", "app'; id; #", "3000", "invalid node script"},
		{"script newline", "webuser", "start", "app.js\nid", "3000", "invalid node script"},
		{"port low", "webuser", "start", "app.js", "80", "invalid node port"},
		{"port text", "webuser", "start", "app.js", "js", "invalid node port"},
	}
	for _, tt := range tests {
		_, err := NodeAppCommand(tt.user, tt.action, tt.script, tt.port)
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestScriptMatchesRejectsShellInput(t *testing.T) {
	for _, script := range []string{"app.js", "bin/server.mjs", "app-2.cjs"} {
		// A dot is allowed inside a name, but a path separator is not.
		if strings.Contains(script, "/") {
			if ScriptMatches(script) {
				t.Errorf("ScriptMatches(%q) = true, want false", script)
			}
			continue
		}
		if !ScriptMatches(script) {
			t.Errorf("ScriptMatches(%q) = false, want true", script)
		}
	}
	for _, script := range []string{"app.js; id", "app'js", "../app.js", "app.js\nrm -rf /"} {
		if ScriptMatches(script) {
			t.Errorf("ScriptMatches(%q) = true, want false", script)
		}
	}
}
