package backup

import (
	"bytes"
	"fmt"
	"io"
	"os/exec"
	"path/filepath"
	"strings"
	"time"
)

const replayTimeLayout = "2006-01-02 15:04:05"

// ReplayWindow is the exact time span covered by database log replay.
type ReplayWindow struct {
	From time.Time
	To   time.Time
}

// replayRunner runs a local command. The small interface keeps replay testable
// without a MySQL server.
type replayRunner interface {
	run(name string, args []string, stdin io.Reader, stdout io.Writer) error
}

type execReplayRunner struct{}

func (execReplayRunner) run(name string, args []string, stdin io.Reader, stdout io.Writer) error {
	cmd := exec.Command(name, args...)
	cmd.Stdin = stdin
	cmd.Stdout = stdout

	var stderr bytes.Buffer
	cmd.Stderr = &stderr

	err := cmd.Run()
	if err != nil && stderr.Len() > 0 {
		return fmt.Errorf("%s: %w: %s", name, err, strings.TrimSpace(stderr.String()))
	}

	return err
}

// ParseReplayTime reads the second precision format sent by the panel.
func ParseReplayTime(value string) (time.Time, error) {
	parsed, err := time.ParseInLocation(replayTimeLayout, value, time.Local)
	if err != nil {
		return time.Time{}, fmt.Errorf("invalid replay time %q", value)
	}

	return parsed, nil
}

// FormatReplayTime writes a replay time with second precision.
func FormatReplayTime(value time.Time) string {
	return value.Format(replayTimeLayout)
}

// ParseReplayWindow reads the optional replay window from daemon params.
func ParseReplayWindow(params map[string]string) (ReplayWindow, bool, error) {
	toValue := strings.TrimSpace(params["replay_to"])
	if toValue == "" {
		return ReplayWindow{}, false, nil
	}

	fromValue := strings.TrimSpace(params["replay_from"])
	if fromValue == "" {
		return ReplayWindow{}, true, fmt.Errorf("log replay needs a backup time")
	}

	from, err := ParseReplayTime(fromValue)
	if err != nil {
		return ReplayWindow{}, true, err
	}
	to, err := ParseReplayTime(toValue)
	if err != nil {
		return ReplayWindow{}, true, err
	}
	if !from.Before(to) {
		return ReplayWindow{}, true, fmt.Errorf("log replay window ends before it starts")
	}

	return ReplayWindow{From: from, To: to}, true, nil
}

func queryOutput(runner replayRunner, cnfFile, query string) (string, error) {
	var out bytes.Buffer
	if err := runner.run("mysql", []string{"--defaults-extra-file=" + cnfFile, "-N", "-B", "-e", query}, nil, &out); err != nil {
		return "", fmt.Errorf("mysql query: %w", err)
	}

	return out.String(), nil
}

func binaryLogFiles(runner replayRunner, cnfFile string) ([]string, error) {
	base, err := queryOutput(runner, cnfFile, "SELECT @@log_bin_basename")
	if err != nil {
		return nil, err
	}

	logDir := "/var/lib/mysql"
	trimmedBase := strings.TrimSpace(base)
	if trimmedBase != "" && trimmedBase != "NULL" {
		logDir = filepath.Dir(trimmedBase)
	}

	listing, err := queryOutput(runner, cnfFile, "SHOW BINARY LOGS")
	if err != nil {
		return nil, err
	}

	files := []string{}
	for _, line := range strings.Split(listing, "\n") {
		fields := strings.Fields(line)
		if len(fields) == 0 {
			continue
		}
		name := fields[0]
		if strings.HasSuffix(name, ".index") {
			continue
		}
		files = append(files, filepath.Join(logDir, name))
	}
	if len(files) == 0 {
		return nil, fmt.Errorf("no binary logs found for replay")
	}

	return files, nil
}

func replayDatabaseLogsWith(runner replayRunner, cnfFile, dbName string, window ReplayWindow, files []string) error {
	if len(files) == 0 {
		return fmt.Errorf("no binary logs found for replay")
	}

	args := []string{
		"--defaults-extra-file=" + cnfFile,
		"--database=" + dbName,
		"--start-datetime=" + FormatReplayTime(window.From),
		"--stop-datetime=" + FormatReplayTime(window.To),
	}
	args = append(args, files...)

	reader, writer := io.Pipe()
	defer reader.Close()

	binlogErr := make(chan error, 1)
	go func() {
		defer writer.Close()
		binlogErr <- runner.run("mysqlbinlog", args, nil, writer)
	}()

	mysqlErr := runner.run("mysql", []string{"--defaults-extra-file=" + cnfFile, dbName}, reader, io.Discard)
	if mysqlErr != nil {
		_ = reader.CloseWithError(mysqlErr)
	}
	if err := <-binlogErr; err != nil {
		return fmt.Errorf("read binary logs: %w", err)
	}
	if mysqlErr != nil {
		return fmt.Errorf("apply binary logs: %w", mysqlErr)
	}

	return nil
}

// ReplayDatabaseLogs applies binary log events from the backup moment up to
// the exact second chosen in the panel or API.
func ReplayDatabaseLogs(rootPass, dbName string, window ReplayWindow) error {
	cnfFile, cleanup, err := writeTempCnf(rootPass)
	if err != nil {
		return err
	}
	defer cleanup()

	runner := execReplayRunner{}
	files, err := binaryLogFiles(runner, cnfFile)
	if err != nil {
		return err
	}

	return replayDatabaseLogsWith(runner, cnfFile, dbName, window, files)
}
