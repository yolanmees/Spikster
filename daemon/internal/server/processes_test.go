package server

import (
	"strings"
	"testing"
)

const psAuxSample = `USER       PID %CPU %MEM    VSZ   RSS TTY      STAT START   TIME COMMAND
root         1  0.0  0.1  16836  9216 ?        Ss   Nov30   0:05 /sbin/init
webuser   1234  9.5  2.4 200000 40000 ?        S    Dec03   1:23 php-fpm: pool webuser
mysql     2345  0.2  8.1 900000 120000 ?       Sl   Nov30  10:11 mysqld
webuser   3456  0.0  0.0   4236   800 ?        S    Dec03   0:00 sleep 30
`

func TestParseProcessTable(t *testing.T) {
	processes := parseProcessTable(psAuxSample)
	if len(processes) != 4 {
		t.Fatalf("got %d processes, want 4", len(processes))
	}

	first := processes[0]
	if first.PID != 1 || first.User != "root" || first.CPU != 0 || first.Memory != 0.1 {
		t.Fatalf("unexpected first process: %+v", first)
	}
	if first.Command != "/sbin/init" {
		t.Fatalf("command = %q, want /sbin/init", first.Command)
	}

	second := processes[1]
	if second.Command != "php-fpm: pool webuser" {
		t.Fatalf("command = %q, want full command", second.Command)
	}
	if second.Time != "1:23" {
		t.Fatalf("time = %q, want 1:23", second.Time)
	}
}

func TestParseProcessTableIgnoresBadRows(t *testing.T) {
	output := "USER PID\nroot ; rm -rf /\nroot 12 not-a-number 1 ? S Nov30 0:01 x\n"
	processes := parseProcessTable(output)
	if len(processes) != 0 {
		t.Fatalf("got %d processes, want 0", len(processes))
	}
}

func TestSortProcesses(t *testing.T) {
	processes := parseProcessTable(psAuxSample)

	sortProcesses(processes, "cpu", true)
	if processes[0].PID != 1234 {
		t.Fatalf("top cpu pid = %d, want 1234", processes[0].PID)
	}

	sortProcesses(processes, "pid", false)
	for i, p := range processes {
		want := []int{1, 1234, 2345, 3456}[i]
		if p.PID != want {
			t.Fatalf("position %d has pid %d, want %d", i, p.PID, want)
		}
	}

	sortProcesses(processes, "user", true)
	if processes[0].User != "webuser" {
		t.Fatalf("top user = %q, want webuser", processes[0].User)
	}
}

func TestSortProcessesFallsBackToCpu(t *testing.T) {
	processes := parseProcessTable(psAuxSample)
	sortProcesses(processes, "unknown; kill", true)
	if processes[0].PID != 1234 {
		t.Fatalf("top process pid = %d, want 1234", processes[0].PID)
	}
}

func TestValidProcessSort(t *testing.T) {
	for _, field := range []string{"pid", "user", "cpu", "memory", "time", "command"} {
		if !validProcessSort(field) {
			t.Errorf("%s should be a valid sort field", field)
		}
	}
	for _, field := range []string{"", "unknown", "pid; rm -rf /"} {
		if validProcessSort(field) {
			t.Errorf("%s should not be a valid sort field", field)
		}
	}
}

func TestKillProcessRejectsUnsafeInput(t *testing.T) {
	for _, pid := range []string{"", "1234; rm -rf /", "-1", "12 34", "0x10", "$(id)", "12345678901"} {
		if err := KillProcess(pid, "TERM"); err == nil || !strings.Contains(err.Error(), "invalid process id") {
			t.Errorf("KillProcess(%q) error = %v, want invalid process id", pid, err)
		}
	}

	for _, signal := range []string{"", "STOP", "9; rm -rf /"} {
		if err := KillProcess("1234", signal); err == nil || !strings.Contains(err.Error(), "invalid signal") {
			t.Errorf("KillProcess signal %q error = %v, want invalid signal", signal, err)
		}
	}
}

func TestDigitsOnly(t *testing.T) {
	if !digitsOnly("1234") {
		t.Fatal("1234 should be digits only")
	}
	for _, value := range []string{"", "12a", "1-2", "1 2", "1\n2", strings.Repeat("1", 11)} {
		if digitsOnly(value) {
			t.Errorf("%q should not be digits only", value)
		}
	}
}
