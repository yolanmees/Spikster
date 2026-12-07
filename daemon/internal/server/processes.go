package server

import (
	"bufio"
	"encoding/json"
	"fmt"
	"os/exec"
	"sort"
	"strconv"
	"strings"
)

// Process is one row of the process table shown in the panel.
type Process struct {
	PID     int     `json:"pid"`
	User    string  `json:"user"`
	CPU     float64 `json:"cpu_percent"`
	Memory  float64 `json:"memory_percent"`
	Time    string  `json:"time"`
	Command string  `json:"command"`
}

// ProcessList is the JSON payload returned to the panel.
type ProcessList struct {
	Processes []Process `json:"processes"`
	Total     int       `json:"total"`
}

// validProcessSort prevents sorting on an unknown field.
func validProcessSort(field string) bool {
	switch field {
	case "pid", "user", "cpu", "memory", "time", "command":
		return true
	default:
		return false
	}
}

// parseProcessTable reads ps aux output. ps prints one header line followed
// by rows with a fixed number of columns, so the command is the last field.
func parseProcessTable(output string) []Process {
	processes := make([]Process, 0)
	scanner := bufio.NewScanner(strings.NewReader(output))
	lineNo := 0

	for scanner.Scan() {
		lineNo++
		if lineNo == 1 {
			continue
		}
		fields := strings.Fields(scanner.Text())
		if len(fields) < 11 {
			continue
		}

		pid, err := strconv.Atoi(fields[1])
		if err != nil || pid <= 0 {
			continue
		}
		cpu, err := strconv.ParseFloat(fields[2], 64)
		if err != nil {
			continue
		}
		memory, err := strconv.ParseFloat(fields[3], 64)
		if err != nil {
			continue
		}

		processes = append(processes, Process{
			PID:     pid,
			User:    fields[0],
			CPU:     cpu,
			Memory:  memory,
			Time:    fields[9],
			Command: truncate(strings.Join(fields[10:], " "), 240),
		})
	}

	return processes
}

// sortProcesses orders the process table by the requested field. Ties use
// pid so that repeated calls give a stable order.
func sortProcesses(processes []Process, field string, descending bool) {
	if !validProcessSort(field) {
		field = "cpu"
	}

	less := func(a, b Process) bool {
		switch field {
		case "pid":
			return a.PID < b.PID
		case "user":
			return strings.ToLower(a.User) < strings.ToLower(b.User)
		case "memory":
			return a.Memory < b.Memory
		case "time":
			return a.Time < b.Time
		case "command":
			return strings.ToLower(a.Command) < strings.ToLower(b.Command)
		default:
			return a.CPU < b.CPU
		}
	}

	sort.SliceStable(processes, func(i, j int) bool {
		if descending {
			return less(processes[j], processes[i])
		}
		return less(processes[i], processes[j])
	})
}

// ProcessListJSON returns the current process table as JSON.
func ProcessListJSON(sortBy string, descending bool) (string, error) {
	out, err := exec.Command("ps", "aux").Output()
	if err != nil {
		return "", fmt.Errorf("list processes: %w", err)
	}

	processes := parseProcessTable(string(out))
	sortProcesses(processes, sortBy, descending)

	data, err := json.Marshal(ProcessList{Processes: processes, Total: len(processes)})
	if err != nil {
		return "", fmt.Errorf("marshal processes: %w", err)
	}

	return string(data), nil
}

// KillProcess sends a signal to one pid. Only digits are accepted, so no
// process group, no group name and no shell syntax can reach the kill call.
func KillProcess(pid string, signal string) error {
	if pid == "" || !digitsOnly(pid) {
		return fmt.Errorf("invalid process id: %q", pid)
	}

	allowed := map[string]bool{"TERM": true, "KILL": true, "INT": true}
	if !allowed[signal] {
		return fmt.Errorf("invalid signal: %q", signal)
	}

	if err := run("kill", "-"+signal, pid); err != nil {
		return fmt.Errorf("kill %s: %w", pid, err)
	}

	return nil
}

func digitsOnly(value string) bool {
	if value == "" || len(value) > 10 {
		return false
	}
	for _, c := range value {
		if c < '0' || c > '9' {
			return false
		}
	}
	return true
}
