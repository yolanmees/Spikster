package site

import (
	"bytes"
	"crypto/rand"
	"encoding/hex"
	"fmt"
	"io"
	"os"
	"os/exec"
	"regexp"
	"sync"
	"syscall"
	"time"
)

const (
	ptySessionMaxOutput = 64 * 1024
	ptySessionMaxRead   = 12000
	ptyMaxSessions      = 32
)

// The timeouts are variables so tests can check expiry without waiting.
var (
	ptySessionIdleTimeout = 2 * time.Minute
	ptySessionMaxAge      = 10 * time.Minute
	ptySessionTick        = 15 * time.Second
)

var ptySessionIDPattern = regexp.MustCompile(`^[a-f0-9]{32}$`)

// PTYSessionResult is the JSON answer for start and read.
type PTYSessionResult struct {
	SessionID string `json:"session_id"`
	Output    string `json:"output,omitempty"`
	Active    bool   `json:"active"`
}

type ptySession struct {
	id       string
	username string
	path     string
	cmd      *exec.Cmd
	stdin    io.WriteCloser

	mu       sync.Mutex
	output   bytes.Buffer
	lastUsed time.Time
	started  time.Time
	stopped  bool
}

var ptySessionStore = struct {
	sync.Mutex
	byID   map[string]*ptySession
	byUser map[string]string
}{
	byID:   make(map[string]*ptySession),
	byUser: make(map[string]string),
}

var ptyReaperOnce sync.Once

// newPTYSessionCommand starts a real pseudo terminal as the site user.
// Tests replace this with a small local process.
func buildPTYSessionScript(username, path string) string {
	inner := fmt.Sprintf("cd %s && exec script -q -e -c /bin/bash /dev/null", shellEscape(path))
	return fmt.Sprintf("#!/bin/bash\nexec su - %s -c %s\n", shellEscape(username), shellEscape(inner))
}

var newPTYSessionCommand = func(username, path string) (*exec.Cmd, func(), error) {
	script := buildPTYSessionScript(username, path)

	tmpFile := fmt.Sprintf("/tmp/spikster_pty_session_%s_%d.sh", username, time.Now().UnixNano())
	if err := os.WriteFile(tmpFile, []byte(script), 0700); err != nil {
		return nil, func() {}, fmt.Errorf("failed to write pty session script: %w", err)
	}

	return exec.Command("/bin/bash", tmpFile), func() { os.Remove(tmpFile) }, nil
}

// StartPTYSession opens one interactive terminal for a site user. The session
// keeps its shell and folder until it is stopped or one of the timeouts hits.
func StartPTYSession(username, path string) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}
	if err := ValidatePTYPath(path); err != nil {
		return "", err
	}

	idBytes := make([]byte, 16)
	if _, err := rand.Read(idBytes); err != nil {
		return "", fmt.Errorf("failed to create terminal session id: %w", err)
	}
	id := hex.EncodeToString(idBytes)

	cmd, cleanup, err := newPTYSessionCommand(username, path)
	if err != nil {
		return "", err
	}

	stdin, err := cmd.StdinPipe()
	if err != nil {
		cleanup()
		return "", fmt.Errorf("failed to open terminal input: %w", err)
	}
	stdout, stdoutWriter, err := os.Pipe()
	if err != nil {
		cleanup()
		return "", fmt.Errorf("failed to open terminal output: %w", err)
	}
	cmd.Stdout = stdoutWriter
	cmd.Stderr = stdoutWriter
	cmd.SysProcAttr = &syscall.SysProcAttr{Setpgid: true}

	if err := cmd.Start(); err != nil {
		stdout.Close()
		stdoutWriter.Close()
		cleanup()
		return "", fmt.Errorf("failed to start terminal session: %w", err)
	}
	stdoutWriter.Close()

	now := time.Now()
	session := &ptySession{
		id:       id,
		username: username,
		path:     path,
		cmd:      cmd,
		stdin:    stdin,
		lastUsed: now,
		started:  now,
	}

	go readPTYSessionOutput(session, stdout)
	go func() {
		_ = cmd.Wait()
		cleanup()
		session.mu.Lock()
		session.stopped = true
		session.mu.Unlock()
		removePTYSession(session.id)
	}()

	ptySessionStore.Lock()
	if oldID := ptySessionStore.byUser[username]; oldID != "" && oldID != id {
		old := ptySessionStore.byID[oldID]
		ptySessionStore.Unlock()
		if old != nil {
			_ = StopPTYSession(oldID, username)
		}
		ptySessionStore.Lock()
	}
	ptySessionStore.byID[id] = session
	ptySessionStore.byUser[username] = id
	count := len(ptySessionStore.byID)
	ptySessionStore.Unlock()

	if count > ptyMaxSessions {
		expirePTYSessions(now)
	}

	ptyReaperOnce.Do(func() {
		go func() {
			ticker := time.NewTicker(ptySessionTick)
			defer ticker.Stop()
			for range ticker.C {
				expirePTYSessions(time.Now())
			}
		}()
	})

	return id, nil
}

func readPTYSessionOutput(session *ptySession, stdout io.ReadCloser) {
	defer stdout.Close()

	buffer := make([]byte, 4096)
	for {
		n, err := stdout.Read(buffer)
		if n > 0 {
			session.mu.Lock()
			_, _ = session.output.Write(buffer[:n])
			if session.output.Len() > ptySessionMaxOutput {
				session.output.Next(session.output.Len() - ptySessionMaxOutput)
			}
			session.mu.Unlock()
		}
		if err != nil {
			return
		}
	}
}

// WritePTYSession sends one allowed command to an open session. The daemon
// checks the list again because a direct socket call can bypass the panel.
func WritePTYSession(id, username, command string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := ValidatePTYCommand(command); err != nil {
		return err
	}

	session := lookupPTYSession(id, username)
	if session == nil {
		return fmt.Errorf("terminal session not found")
	}

	session.mu.Lock()
	defer session.mu.Unlock()

	if session.stopped {
		return fmt.Errorf("terminal session has ended")
	}
	if _, err := io.WriteString(session.stdin, command+"\n"); err != nil {
		session.stopped = true
		return fmt.Errorf("failed to write to terminal session: %w", err)
	}
	session.lastUsed = time.Now()
	return nil
}

// ReadPTYSession returns new output and clears the buffer. Active is false
// once the shell has exited or the session was stopped.
func ReadPTYSession(id, username string) (string, bool, error) {
	if err := validateUsername(username); err != nil {
		return "", false, err
	}
	session := lookupPTYSession(id, username)
	if session == nil {
		return "", false, fmt.Errorf("terminal session not found")
	}

	session.mu.Lock()
	defer session.mu.Unlock()

	output := normalizePTYOutput(session.output.String())
	if len(output) > ptySessionMaxRead {
		output = output[len(output)-ptySessionMaxRead:]
	}
	session.output.Reset()

	return output, !session.stopped, nil
}

// StopPTYSession closes the input and kills the shell. It is safe to call it
// twice, for example from the reaper and from a panel request.
func StopPTYSession(id, username string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	session := lookupPTYSession(id, username)
	if session == nil {
		return fmt.Errorf("terminal session not found")
	}

	session.mu.Lock()
	if session.stopped {
		session.mu.Unlock()
		return nil
	}
	session.stopped = true
	_ = session.stdin.Close()
	if session.cmd.Process != nil {
		// Kill the whole group so no shell child is left behind.
		if err := syscall.Kill(-session.cmd.Process.Pid, syscall.SIGKILL); err != nil {
			_ = session.cmd.Process.Kill()
		}
	}
	session.mu.Unlock()

	removePTYSession(id)
	return nil
}

func lookupPTYSession(id, username string) *ptySession {
	if !ptySessionIDPattern.MatchString(id) {
		return nil
	}
	if err := validateUsername(username); err != nil {
		return nil
	}

	ptySessionStore.Lock()
	defer ptySessionStore.Unlock()

	session := ptySessionStore.byID[id]
	if session == nil || session.username != username {
		return nil
	}
	return session
}

func removePTYSession(id string) {
	ptySessionStore.Lock()
	defer ptySessionStore.Unlock()

	session := ptySessionStore.byID[id]
	if session == nil {
		return
	}
	delete(ptySessionStore.byID, id)
	if ptySessionStore.byUser[session.username] == id {
		delete(ptySessionStore.byUser, session.username)
	}
}

func expirePTYSessions(now time.Time) {
	ptySessionStore.Lock()
	sessions := make([]*ptySession, 0, len(ptySessionStore.byID))
	for _, session := range ptySessionStore.byID {
		sessions = append(sessions, session)
	}
	ptySessionStore.Unlock()

	for _, session := range sessions {
		session.mu.Lock()
		idle := now.Sub(session.lastUsed)
		age := now.Sub(session.started)
		stopped := session.stopped
		session.mu.Unlock()

		if stopped || idle >= ptySessionIdleTimeout || age >= ptySessionMaxAge {
			_ = StopPTYSession(session.id, session.username)
		}
	}
}
