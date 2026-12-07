package backup

import (
	"errors"
	"io"
	"reflect"
	"testing"
)

type replayCall struct {
	name string
	args []string
}

type fakeReplayRunner struct {
	calls        []replayCall
	responses    map[string]string
	binlogOutput string
	capturedSQL  string
	errFor       string
}

func (f *fakeReplayRunner) run(name string, args []string, stdin io.Reader, stdout io.Writer) error {
	f.calls = append(f.calls, replayCall{name: name, args: append([]string(nil), args...)})
	if name == f.errFor {
		return errors.New("command failed")
	}

	if name == "mysql" {
		for i, arg := range args {
			if arg == "-e" && i+1 < len(args) {
				_, _ = io.WriteString(stdout, f.responses[args[i+1]])

				break
			}
		}
	}
	if name == "mysqlbinlog" {
		_, _ = io.WriteString(stdout, f.binlogOutput)
	}
	if stdin != nil {
		input, err := io.ReadAll(stdin)
		if err != nil {
			return err
		}
		f.capturedSQL += string(input)
	}

	return nil
}

func (f *fakeReplayRunner) callsFor(name string) []replayCall {
	found := []replayCall{}
	for _, call := range f.calls {
		if call.name == name {
			found = append(found, call)
		}
	}

	return found
}

func TestParseReplayWindow(t *testing.T) {
	tests := []struct {
		name    string
		from    string
		to      string
		wantOK  bool
		wantErr bool
	}{
		{name: "no replay", from: "", to: ""},
		{name: "valid second", from: "2026-12-05 12:00:00", to: "2026-12-05 12:34:56", wantOK: true},
		{name: "missing backup time", from: "", to: "2026-12-05 12:34:56", wantOK: true, wantErr: true},
		{name: "bad timestamp", from: "2026-12-05 12:00:00", to: "yesterday", wantOK: true, wantErr: true},
		{name: "window ends first", from: "2026-12-05 13:00:00", to: "2026-12-05 12:34:56", wantOK: true, wantErr: true},
	}

	for _, test := range tests {
		t.Run(test.name, func(t *testing.T) {
			window, ok, err := ParseReplayWindow(map[string]string{
				"replay_from": test.from,
				"replay_to":   test.to,
			})
			if test.wantErr && err == nil {
				t.Fatalf("ParseReplayWindow(%q, %q) did not fail", test.from, test.to)
			}
			if !test.wantErr && err != nil {
				t.Fatalf("ParseReplayWindow(%q, %q) failed: %v", test.from, test.to, err)
			}
			if ok != test.wantOK {
				t.Fatalf("replay wanted = %t, got %t", test.wantOK, ok)
			}
			if test.wantOK && !test.wantErr && (FormatReplayTime(window.From) != test.from || FormatReplayTime(window.To) != test.to) {
				t.Fatalf("window = %s to %s, want %s to %s",
					FormatReplayTime(window.From), FormatReplayTime(window.To), test.from, test.to)
			}
		})
	}
}

func TestBinaryLogFilesFromServerBasename(t *testing.T) {
	runner := &fakeReplayRunner{responses: map[string]string{
		"SELECT @@log_bin_basename": "/var/lib/mysql/site-bin\n",
		"SHOW BINARY LOGS":          "site-bin.000001 120\nsite-bin.000002 4\nsite-bin.index 30\n",
	}}

	files, err := binaryLogFiles(runner, "/tmp/spikster.cnf")
	if err != nil {
		t.Fatalf("binaryLogFiles failed: %v", err)
	}
	want := []string{"/var/lib/mysql/site-bin.000001", "/var/lib/mysql/site-bin.000002"}
	if !reflect.DeepEqual(files, want) {
		t.Fatalf("files = %v, want %v", files, want)
	}
}

func TestBinaryLogFilesFailsWithoutLogs(t *testing.T) {
	runner := &fakeReplayRunner{responses: map[string]string{
		"SELECT @@log_bin_basename": "NULL\n",
		"SHOW BINARY LOGS":          "",
	}}

	if _, err := binaryLogFiles(runner, "/tmp/spikster.cnf"); err == nil {
		t.Fatal("binaryLogFiles did not fail without logs")
	}
}

func TestReplayDatabaseLogsUsesExactSecond(t *testing.T) {
	window, replay, err := ParseReplayWindow(map[string]string{
		"replay_from": "2026-12-05 12:00:00",
		"replay_to":   "2026-12-05 12:34:56",
	})
	if err != nil || !replay {
		t.Fatalf("ParseReplayWindow failed: replay=%t err=%v", replay, err)
	}

	runner := &fakeReplayRunner{binlogOutput: "INSERT INTO orders VALUES (7);\n"}
	files := []string{"/var/lib/mysql/site-bin.000001"}
	if err := replayDatabaseLogsWith(runner, "/tmp/spikster.cnf", "site_user", window, files); err != nil {
		t.Fatalf("replayDatabaseLogsWith failed: %v", err)
	}

	binlogs := runner.callsFor("mysqlbinlog")
	if len(binlogs) != 1 {
		t.Fatalf("mysqlbinlog calls = %d, want 1", len(binlogs))
	}
	wantArgs := []string{
		"--defaults-extra-file=/tmp/spikster.cnf",
		"--database=site_user",
		"--start-datetime=2026-12-05 12:00:00",
		"--stop-datetime=2026-12-05 12:34:56",
		"/var/lib/mysql/site-bin.000001",
	}
	if !reflect.DeepEqual(binlogs[0].args, wantArgs) {
		t.Fatalf("mysqlbinlog args = %v, want %v", binlogs[0].args, wantArgs)
	}

	mysql := runner.callsFor("mysql")
	if len(mysql) != 1 || !reflect.DeepEqual(mysql[0].args, []string{"--defaults-extra-file=/tmp/spikster.cnf", "site_user"}) {
		t.Fatalf("mysql calls = %v, want one apply call", mysql)
	}
	if runner.capturedSQL != runner.binlogOutput {
		t.Fatalf("applied SQL = %q, want %q", runner.capturedSQL, runner.binlogOutput)
	}
}

func TestReplayDatabaseLogsReportsCommandErrors(t *testing.T) {
	window, _, err := ParseReplayWindow(map[string]string{
		"replay_from": "2026-12-05 12:00:00",
		"replay_to":   "2026-12-05 12:34:56",
	})
	if err != nil {
		t.Fatalf("ParseReplayWindow failed: %v", err)
	}

	for _, command := range []string{"mysqlbinlog", "mysql"} {
		runner := &fakeReplayRunner{errFor: command}
		err := replayDatabaseLogsWith(runner, "/tmp/spikster.cnf", "site_user", window, []string{"/var/lib/mysql/site-bin.000001"})
		if err == nil {
			t.Fatalf("no error for %s", command)
		}
	}
}
