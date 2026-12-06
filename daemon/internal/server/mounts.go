package server

import (
	"bufio"
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strings"
)

var (
	mountDevicePattern = regexp.MustCompile(`^(/dev/[A-Za-z0-9._-]+|UUID=[A-Za-z0-9-]+|LABEL=[A-Za-z0-9._-]+)$`)
	mountPointPattern  = regexp.MustCompile(`^/(mnt|srv|media)/[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$`)
	mountOptionPattern = regexp.MustCompile(`^[a-z][a-z0-9_=-]*$`)
)

var allowedMountTypes = map[string]bool{
	"ext2":  true,
	"ext3":  true,
	"ext4":  true,
	"xfs":   true,
	"btrfs": true,
	"vfat":  true,
	"tmpfs": true,
	"nfs":   true,
	"nfs4":  true,
}

var allowedMountOptions = map[string]bool{
	"defaults": true,
	"rw":       true,
	"ro":       true,
	"noauto":   true,
	"nosuid":   true,
	"nodev":    true,
	"noexec":   true,
	"atime":    true,
	"noatime":  true,
	"relatime": true,
	"_netdev":  true,
}

// MountEntry is one line in the fstab file.
type MountEntry struct {
	Device     string `json:"device"`
	MountPoint string `json:"mount_point"`
	FsType     string `json:"fs_type"`
	Options    string `json:"options"`
}

// MountList is the JSON payload returned to the panel.
type MountList struct {
	Mounts []MountEntry `json:"mounts"`
	Total  int          `json:"total"`
}

func validateMount(entry MountEntry) error {
	if !mountDevicePattern.MatchString(entry.Device) {
		return fmt.Errorf("unsupported device: %q", entry.Device)
	}
	if !mountPointPattern.MatchString(entry.MountPoint) {
		return fmt.Errorf("unsafe mount point: %q", entry.MountPoint)
	}
	for _, part := range strings.Split(strings.TrimPrefix(entry.MountPoint, "/"), "/") {
		if part == "." || part == ".." {
			return fmt.Errorf("unsafe mount point: %q", entry.MountPoint)
		}
	}
	if !allowedMountTypes[entry.FsType] {
		return fmt.Errorf("unsupported file system: %q", entry.FsType)
	}

	options := entry.Options
	if options == "" {
		options = "defaults"
	}
	for _, option := range strings.Split(options, ",") {
		if !mountOptionPattern.MatchString(option) || !allowedMountOptions[option] {
			return fmt.Errorf("unsupported mount option: %q", option)
		}
	}

	return nil
}

func mountEntryLine(entry MountEntry) string {
	options := entry.Options
	if options == "" {
		options = "defaults"
	}
	return fmt.Sprintf("%s %s %s %s 0 2", entry.Device, entry.MountPoint, entry.FsType, options)
}

// parseFstab reads the usable lines of an fstab file. Comments and system
// lines with fewer than four fields are ignored.
func parseFstab(path string) ([]MountEntry, error) {
	file, err := os.Open(path)
	if err != nil {
		return nil, fmt.Errorf("read %s: %w", path, err)
	}
	defer file.Close()

	entries := make([]MountEntry, 0)
	scanner := bufio.NewScanner(file)
	for scanner.Scan() {
		line := strings.TrimSpace(scanner.Text())
		if line == "" || strings.HasPrefix(line, "#") {
			continue
		}

		fields := strings.Fields(line)
		if len(fields) < 4 {
			continue
		}

		entries = append(entries, MountEntry{
			Device:     fields[0],
			MountPoint: fields[1],
			FsType:     fields[2],
			Options:    fields[3],
		})
	}

	if err := scanner.Err(); err != nil {
		return nil, fmt.Errorf("scan %s: %w", path, err)
	}

	return entries, nil
}

// MountListJSON returns the fstab mount entries as JSON.
func MountListJSON(path string) (string, error) {
	entries, err := parseFstab(path)
	if err != nil {
		return "", err
	}

	data, err := json.Marshal(MountList{Mounts: entries, Total: len(entries)})
	if err != nil {
		return "", fmt.Errorf("marshal mounts: %w", err)
	}

	return string(data), nil
}

// AddMount appends a checked entry to fstab. The old file is kept as a backup
// next to fstab. The mount is not applied here, so a bad device cannot break
// a running server before the next boot.
func AddMount(path string, entry MountEntry) error {
	if err := validateMount(entry); err != nil {
		return err
	}

	entries, err := parseFstab(path)
	if err != nil {
		return err
	}
	for _, existing := range entries {
		if existing.MountPoint == entry.MountPoint {
			return fmt.Errorf("mount point is already in use: %s", entry.MountPoint)
		}
	}

	original, err := os.ReadFile(path)
	if err != nil {
		return fmt.Errorf("read %s: %w", path, err)
	}

	backup := path + ".spikster-bak"
	if err := os.WriteFile(backup, original, 0600); err != nil {
		return fmt.Errorf("write backup: %w", err)
	}

	updated := string(original)
	if updated != "" && !strings.HasSuffix(updated, "\n") {
		updated += "\n"
	}
	updated += mountEntryLine(entry) + "\n"

	if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
		if restoreErr := os.WriteFile(path, original, 0644); restoreErr != nil {
			return fmt.Errorf("write %s: %v, restore failed: %w", path, err, restoreErr)
		}
		return fmt.Errorf("write %s: %w", path, err)
	}

	return nil
}
