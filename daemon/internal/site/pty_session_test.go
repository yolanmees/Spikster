package site

import (
	"os/exec"
	"strings"
	"testing"
	"time"
)

func useFakePTYCommand(t *testing.T) {
	t.Helper()

	original := newPTYSessionCommand
	newPTYSessionCommand = func(username, path string) (*exec.Cmd, func(), error) {
		return exec.Command("cat"), func() {}, nil
	}

	t.Cleanup(func() {
		newPTYSessionCommand = original
		ptySessionStore.Lock()
		for id, session := range ptySessionStore.byID {
			session.mu.Lock()
			session.stopped = true
			_ = session.stdin.Close()
			if session.cmd.Process != nil {
				_ = session.cmd.Process.Kill()
			}
			session.mu.Unlock()
			delete(ptySessionStore.byID, id)
		}
		ptySessionStore.byUser = make(map[string]string)
		ptySessionStore.Unlock()
	})
}

func TestBuildPTYSessionScriptOpensAnInteractiveShell(t *testing.T) {
	script := buildPTYSessionScript("webuser", "/home/webuser/example.com")

	if !strings.Contains(script, "exec su - 'webuser' -c") {
		t.Fatalf("script does not run as the site user: %s", script)
	}
	if !strings.Contains(script, "script -q -e -c /bin/bash /dev/null") {
		t.Fatalf("script does not open a real terminal: %s", script)
	}
	if !strings.Contains(script, `cd '\''/home/webuser/example.com'\''`) {
		t.Fatalf("script does not enter the site folder: %s", script)
	}
}

func TestPTYSessionStartWriteReadStop(t *testing.T) {
	useFakePTYCommand(t)

	id, err := StartPTYSession("webuser", "/home/webuser/example.com")
	if err != nil {
		t.Fatalf("StartPTYSession error = %v", err)
	}
	if !ptySessionIDPattern.MatchString(id) {
		t.Fatalf("session id = %q, want 32 hex characters", id)
	}

	if err := WritePTYSession(id, "webuser", "pwd"); err != nil {
		t.Fatalf("WritePTYSession error = %v", err)
	}

	var output string
	var active bool
	for attempt := 0; attempt < 50; attempt++ {
		output, active, err = ReadPTYSession(id, "webuser")
		if err != nil {
			t.Fatalf("ReadPTYSession error = %v", err)
		}
		if output == "pwd" {
			break
		}
		time.Sleep(10 * time.Millisecond)
	}
	if output != "pwd" || !active {
		t.Fatalf("read = %q, active = %v, want pwd and true", output, active)
	}

	output, _, err = ReadPTYSession(id, "webuser")
	if err != nil {
		t.Fatalf("second ReadPTYSession error = %v", err)
	}
	if output != "" {
		t.Fatalf("second read = %q, want empty buffer", output)
	}

	if err := StopPTYSession(id, "webuser"); err != nil {
		t.Fatalf("StopPTYSession error = %v", err)
	}
	if err := StopPTYSession(id, "webuser"); err == nil {
		t.Fatal("second StopPTYSession succeeded, want not found")
	}
	if err := WritePTYSession(id, "webuser", "pwd"); err == nil {
		t.Fatal("write to a stopped session succeeded, want error")
	}
	if _, _, err := ReadPTYSession(id, "webuser"); err == nil {
		t.Fatal("read of a stopped session succeeded, want error")
	}
}

func TestPTYSessionWriteUsesTheSameCommandList(t *testing.T) {
	useFakePTYCommand(t)

	id, err := StartPTYSession("webuser", "/home/webuser/example.com")
	if err != nil {
		t.Fatalf("StartPTYSession error = %v", err)
	}

	if err := WritePTYSession(id, "webuser", "pwd; id"); err == nil {
		t.Fatal("unlisted command was written, want error")
	}
	output, _, err := ReadPTYSession(id, "webuser")
	if err != nil {
		t.Fatalf("ReadPTYSession error = %v", err)
	}
	if strings.Contains(output, "pwd; id") {
		t.Fatalf("blocked command reached the shell: %q", output)
	}
}

func TestPTYSessionIsBoundToItsUser(t *testing.T) {
	useFakePTYCommand(t)

	id, err := StartPTYSession("webuser", "/home/webuser/example.com")
	if err != nil {
		t.Fatalf("StartPTYSession error = %v", err)
	}

	if err := WritePTYSession(id, "otheruser", "pwd"); err == nil {
		t.Fatal("another user wrote to the session, want error")
	}
	if _, _, err := ReadPTYSession(id, "otheruser"); err == nil {
		t.Fatal("another user read the session, want error")
	}
	if err := StopPTYSession(id, "otheruser"); err == nil {
		t.Fatal("another user stopped the session, want error")
	}
}

func TestPTYSessionRejectsBadStartInput(t *testing.T) {
	useFakePTYCommand(t)

	if _, err := StartPTYSession("bad;user", "/home/webuser/example.com"); err == nil {
		t.Fatal("bad username started a session, want error")
	}
	if _, err := StartPTYSession("webuser", "/etc"); err == nil {
		t.Fatal("path outside the site started a session, want error")
	}
}

func TestPTYSessionExpiresOnIdleAndOnAge(t *testing.T) {
	useFakePTYCommand(t)

	idleID, err := StartPTYSession("webuser", "/home/webuser/example.com")
	if err != nil {
		t.Fatalf("StartPTYSession error = %v", err)
	}
	ageID, err := StartPTYSession("otheruser", "/home/otheruser/example.com")
	if err != nil {
		t.Fatalf("StartPTYSession error = %v", err)
	}

	expirePTYSessions(time.Now().Add(ptySessionIdleTimeout + time.Second))

	if _, _, err := ReadPTYSession(idleID, "webuser"); err == nil {
		t.Fatal("idle session is still open, want expiry")
	}
	if _, _, err := ReadPTYSession(ageID, "otheruser"); err == nil {
		t.Fatal("old session is still open, want expiry")
	}
}

func TestPTYSessionKeepsOnlyOneSessionPerUser(t *testing.T) {
	useFakePTYCommand(t)

	first, err := StartPTYSession("webuser", "/home/webuser/example.com")
	if err != nil {
		t.Fatalf("first StartPTYSession error = %v", err)
	}
	second, err := StartPTYSession("webuser", "/home/webuser/example.com")
	if err != nil {
		t.Fatalf("second StartPTYSession error = %v", err)
	}

	if _, _, err := ReadPTYSession(first, "webuser"); err == nil {
		t.Fatal("old session is still open, want one session per user")
	}
	if err := WritePTYSession(second, "webuser", "pwd"); err != nil {
		t.Fatalf("WritePTYSession error = %v", err)
	}
}
