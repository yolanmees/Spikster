package site

import (
	"strings"
	"testing"
)

func TestSupervisorConfigTextSetsAutoRestart(t *testing.T) {
	on, err := SupervisorConfigText("webuser", "node app.js", true)
	if err != nil {
		t.Fatalf("on error = %v", err)
	}
	if !strings.Contains(on, "autorestart=true") {
		t.Errorf("on config = %q, want autorestart=true", on)
	}

	off, err := SupervisorConfigText("webuser", "node app.js", false)
	if err != nil {
		t.Fatalf("off error = %v", err)
	}
	if !strings.Contains(off, "autorestart=false") {
		t.Errorf("off config = %q, want autorestart=false", off)
	}
}

func TestSupervisorConfigTextRejectsBadInput(t *testing.T) {
	tests := []struct {
		name   string
		user   string
		script string
	}{
		{"username", "bad;user", "node app.js"},
		{"empty script", "webuser", ""},
		{"shell", "webuser", "node app.js; id"},
		{"path", "webuser", "../app.js"},
		{"newline", "webuser", "node app.js\nid"},
	}
	for _, tt := range tests {
		_, err := SupervisorConfigText(tt.user, tt.script, true)
		if err == nil {
			t.Errorf("%s: expected error", tt.name)
		}
	}
}
