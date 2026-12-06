package server

import (
	"bufio"
	"encoding/json"
	"fmt"
	"os/exec"
	"strconv"
	"strings"
)

// Disk is one mounted file system shown in the panel.
type Disk struct {
	Filesystem string `json:"filesystem"`
	SizeBytes  int64  `json:"size_bytes"`
	UsedBytes  int64  `json:"used_bytes"`
	FreeBytes  int64  `json:"free_bytes"`
	UsePercent int    `json:"use_percent"`
	MountPoint string `json:"mount_point"`
}

// DiskList is the JSON payload returned to the panel.
type DiskList struct {
	Disks []Disk `json:"disks"`
	Total int    `json:"total"`
}

// parseDiskTable reads df -PB1 output. Sizes are whole bytes so the panel can
// format them without guessing the unit. Mount points may contain spaces.
func parseDiskTable(output string) []Disk {
	disks := make([]Disk, 0)
	scanner := bufio.NewScanner(strings.NewReader(output))
	lineNo := 0

	for scanner.Scan() {
		lineNo++
		if lineNo == 1 {
			continue
		}

		fields := strings.Fields(scanner.Text())
		if len(fields) < 6 {
			continue
		}

		size, err := strconv.ParseInt(fields[1], 10, 64)
		if err != nil || size < 0 {
			continue
		}
		used, err := strconv.ParseInt(fields[2], 10, 64)
		if err != nil || used < 0 {
			continue
		}
		free, err := strconv.ParseInt(fields[3], 10, 64)
		if err != nil || free < 0 {
			continue
		}

		percent, err := strconv.Atoi(strings.TrimSuffix(fields[4], "%"))
		if err != nil || percent < 0 || percent > 100 {
			continue
		}

		mount := strings.Join(fields[5:], " ")
		if !strings.HasPrefix(mount, "/") {
			continue
		}

		disks = append(disks, Disk{
			Filesystem: truncate(fields[0], 240),
			SizeBytes:  size,
			UsedBytes:  used,
			FreeBytes:  free,
			UsePercent: percent,
			MountPoint: truncate(mount, 240),
		})
	}

	return disks
}

// DiskListJSON returns the mounted file systems as JSON.
func DiskListJSON() (string, error) {
	out, err := exec.Command("df", "-PB1").Output()
	if err != nil {
		return "", fmt.Errorf("list disks: %w", err)
	}

	disks := parseDiskTable(string(out))
	data, err := json.Marshal(DiskList{Disks: disks, Total: len(disks)})
	if err != nil {
		return "", fmt.Errorf("marshal disks: %w", err)
	}

	return string(data), nil
}
