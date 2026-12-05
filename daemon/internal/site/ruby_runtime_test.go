package site

import (
	"strings"
	"testing"
)

func TestRubyAppCommandUsesValidatedValues(t *testing.T) {
	start, err := RubyAppCommand("webuser", "start", "config.ru", "9200")
	if err != nil {
		t.Fatalf("start error = %v", err)
	}
	wantStart := "cd '/home/webuser/web' && puma -b 'tcp://127.0.0.1:9200' 'config.ru'"
	if start != wantStart {
		t.Errorf("start = %q, want %q", start, wantStart)
	}

	stop, err := RubyAppCommand("webuser", "stop", "", "9200")
	if err != nil {
		t.Fatalf("stop error = %v", err)
	}
	wantStop := "supervisorctl remove 'spikster_webuser'"
	if stop != wantStop {
		t.Errorf("stop = %q, want %q", stop, wantStop)
	}
}

func TestRubyAppCommandRejectsBadInput(t *testing.T) {
	tests := []struct {
		name   string
		user   string
		action string
		script string
		port   string
		want   string
	}{
		{"username", "bad;user", "start", "config.ru", "9292", "invalid username"},
		{"action", "webuser", "restart", "config.ru", "9292", "invalid ruby action"},
		{"empty script", "webuser", "start", "", "9292", "invalid ruby script"},
		{"script path", "webuser", "start", "../config.ru", "9292", "invalid ruby script"},
		{"script quote", "webuser", "start", "config'; id; #", "9292", "invalid ruby script"},
		{"script newline", "webuser", "start", "config.ru\nid", "9292", "invalid ruby script"},
		{"port low", "webuser", "start", "config.ru", "80", "invalid ruby port"},
		{"port text", "webuser", "start", "config.ru", "rb", "invalid ruby port"},
	}
	for _, tt := range tests {
		_, err := RubyAppCommand(tt.user, tt.action, tt.script, tt.port)
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestScriptMatchesRubyRejectsShellInput(t *testing.T) {
	for _, script := range []string{"config.ru", "app.rb", "server-2.rb"} {
		if !ScriptMatchesRuby(script) {
			t.Errorf("ScriptMatchesRuby(%q) = false, want true", script)
		}
	}
	for _, script := range []string{"config.ru; id", "conf'ig.ru", "../config.ru", "config.ru\nrm -rf /", "bin/config.ru"} {
		if ScriptMatchesRuby(script) {
			t.Errorf("ScriptMatchesRuby(%q) = true, want false", script)
		}
	}
}
