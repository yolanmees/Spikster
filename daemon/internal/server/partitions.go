package server

import (
	"context"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"time"
)

const (
	partitionCommandTimeout = 30 * time.Second
	partitionMinStart       = 1     // MiB, keep the first megabyte free
	partitionMaxStart       = 65536 // 64 GiB offset is more than any disk needs here
	partitionMinSize        = 1     // MiB
)

var (
	// Only whole disks in /dev are accepted. Numbers are not allowed so a
	// partition device or a path with shell text never reaches sfdisk.
	partitionDevicePattern = regexp.MustCompile(`^/dev/(?:sd[a-z]|vd[a-z]|nvme[0-9]+n[0-9]+|mmcblk[0-9]+)$`)
	partitionSizePattern   = regexp.MustCompile(`^([0-9]+)([MGT])$`)
)

// validatePartitionDevice checks the device before any command runs.
func validatePartitionDevice(device string) error {
	if !partitionDevicePattern.MatchString(device) {
		return fmt.Errorf("unsupported disk: %q", device)
	}
	info, err := os.Stat(device)
	if err != nil {
		return fmt.Errorf("disk not found: %q", device)
	}
	// A regular file in /dev would fool a path check. sfdisk must only see a
	// real block device.
	if info.Mode()&os.ModeDevice == 0 || info.Mode()&os.ModeCharDevice != 0 {
		return fmt.Errorf("not a block device: %q", device)
	}
	return nil
}

// parsePartitionSize turns a plain size such as 10G or 512M into MiB.
// Suffixes are limited to MiB, GiB and TiB. No units like % or sectors are
// accepted, so the value written to sfdisk is always a plain number.
func parsePartitionSize(size string) (int64, error) {
	match := partitionSizePattern.FindStringSubmatch(size)
	if match == nil {
		return 0, fmt.Errorf("unsupported partition size: %q", size)
	}
	value, err := strconv.ParseInt(match[1], 10, 64)
	if err != nil {
		return 0, fmt.Errorf("unsupported partition size: %q", size)
	}
	factor := int64(1)
	switch match[2] {
	case "G":
		factor = 1024
	case "T":
		factor = 1024 * 1024
	}
	if value <= 0 || value > (1<<62)/factor {
		return 0, fmt.Errorf("unsupported partition size: %q", size)
	}
	return value * factor, nil
}

// diskIsInUse reports whether any partition of the disk is mounted. A mounted
// file system must never have its partition table rewritten.
func diskIsInUse(device string) (bool, error) {
	return diskIsInUseFromFile("/proc/mounts", device)
}

// diskIsInUseFromFile checks a mounts file. The path is separate so tests can
// use a fixture instead of the host mounts table.
func diskIsInUseFromFile(path, device string) (bool, error) {
	content, err := os.ReadFile(path)
	if err != nil {
		return false, fmt.Errorf("read mounts: %w", err)
	}
	prefix := device
	for _, line := range strings.Split(string(content), "\n") {
		fields := strings.Fields(line)
		if len(fields) == 0 || !strings.HasPrefix(fields[0], prefix) {
			continue
		}
		rest := strings.TrimPrefix(fields[0], prefix)
		if rest == "" || (len(rest) == 1 && rest[0] >= '0' && rest[0] <= '9') || (len(rest) == 2 && rest[0] == 'p' && rest[1] >= '0' && rest[1] <= '9') {
			return true, nil
		}
	}
	return false, nil
}

// CreatePartition adds one primary partition at the given offset with the
// given size. Both values are in MiB. The caller must pass a confirm flag.
// No existing partition is touched and sfdisk only appends a new line.
func CreatePartition(device, startMiB, sizeMiB string, confirmed bool) error {
	if err := validatePartitionDevice(device); err != nil {
		return err
	}
	if !confirmed {
		return fmt.Errorf("partition creation needs confirmation")
	}

	start, err := parsePartitionSize(startMiB)
	if err != nil {
		return err
	}
	size, err := parsePartitionSize(sizeMiB)
	if err != nil {
		return err
	}
	if start < partitionMinStart || start > partitionMaxStart {
		return fmt.Errorf("partition start is outside the allowed range")
	}
	if size < partitionMinSize {
		return fmt.Errorf("partition size is too small")
	}

	inUse, err := diskIsInUse(device)
	if err != nil {
		return err
	}
	if inUse {
		return fmt.Errorf("disk has a mounted partition: %s", device)
	}

	// Ask sfdisk to append one partition to the current table. The input is
	// built from checked numbers only. No shell is involved.
	script := fmt.Sprintf("start=%d,size=%d,type=83\n", start, size)
	ctx, cancel := context.WithTimeout(context.Background(), partitionCommandTimeout)
	defer cancel()

	cmd := exec.CommandContext(ctx, "sfdisk", "--append", "--no-reread", device)
	cmd.Stdin = strings.NewReader(script)
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("create partition on %s: %s: %w", device, strings.TrimSpace(string(out)), err)
	}

	return nil
}

// partitionName turns a disk path into its partition device name. Only used
// after the device has passed validatePartitionDevice.
func partitionName(device string) string {
	base := filepath.Base(device)
	if strings.HasPrefix(base, "mmcblk") || strings.HasPrefix(base, "nvme") {
		return device + "p1"
	}
	return device + "1"
}
