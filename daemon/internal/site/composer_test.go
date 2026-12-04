package site

import (
	"strings"
	"testing"
)

func TestComposerCommandUsesAllowlistedActions(t *testing.T) {
	for _, action := range []string{"install", "update"} {
		cmd, err := composerCommand("webuser", action)
		if err != nil {
			t.Fatalf("composerCommand(%s) error = %v", action, err)
		}
		want := "cd '/home/webuser/web' && composer " + action + " --no-interaction --no-progress 2>&1"
		if cmd != want {
			t.Errorf("composerCommand(%s) = %q, want %q", action, cmd, want)
		}
	}
}

func TestComposerCommandRejectsBadInput(t *testing.T) {
	tests := []struct {
		name   string
		user   string
		action string
		want   string
	}{
		{"username", "bad;user", "install", "invalid username"},
		{"action", "webuser", "install; rm -rf /", "invalid composer action"},
		{"empty action", "webuser", "", "invalid composer action"},
	}
	for _, tt := range tests {
		_, err := composerCommand(tt.user, tt.action)
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("composerCommand(%s) error = %v, want %s", tt.name, err, tt.want)
		}
	}
}
