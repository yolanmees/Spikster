package server

import (
	"bufio"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"os/exec"
	"regexp"
	"strings"
	"time"
)

const (
	mountBackupSuffix   = ".spikster-bak"
	mountCommandTimeout = 30 * time.Second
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
	Mounts          []MountEntry `json:"mounts"`
	Total           int          `json:"total"`
	BackupAvailable bool         `json:"backup_available"`
}

func validateMount(entry MountEntry) error {
	if !mountDevicePattern.MatchString(entry.Device) {
		return fmt.Errorf("unsupported device: %q", entry.Device)
	}
	if err := validateMountPoint(entry.MountPoint); err != nil {
		return err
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

func validateMountPoint(mountPoint string) error {
	if !mountPointPattern.MatchString(mountPoint) {
		return fmt.Errorf("unsafe mount point: %q", mountPoint)
	}
	for _, part := range strings.Split(strings.TrimPrefix(mountPoint, "/"), "/") {
		if part == "." || part == ".." {
			return fmt.Errorf("unsafe mount point: %q", mountPoint)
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

	return parseFstabReader(file)
}

func parseFstabReader(reader io.Reader) ([]MountEntry, error) {
	entries := make([]MountEntry, 0)
	scanner := bufio.NewScanner(reader)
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
		return nil, fmt.Errorf("scan fstab: %w", err)
	}

	return entries, nil
}

// MountListJSON returns the fstab mount entries as JSON.
func MountListJSON(path string) (string, error) {
	entries, err := parseFstab(path)
	if err != nil {
		return "", err
	}

	_, backupErr := os.Stat(path + mountBackupSuffix)
	payload := MountList{
		Mounts:          entries,
		Total:           len(entries),
		BackupAvailable: backupErr == nil,
	}
	data, err := json.Marshal(payload)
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

	backup := path + mountBackupSuffix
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

// EditMount replaces the device, file system and options of an existing
// fstab entry. The mount point itself cannot change here. The old file is
// kept as a backup. The new entry is checked before anything is written.
func EditMount(path string, entry MountEntry) error {
	if err := validateMount(entry); err != nil {
		return err
	}

	entries, err := parseFstab(path)
	if err != nil {
		return err
	}

	found := false
	for _, existing := range entries {
		if existing.MountPoint == entry.MountPoint {
			found = true
			break
		}
	}
	if !found {
		return fmt.Errorf("mount entry not found: %s", entry.MountPoint)
	}

	original, err := os.ReadFile(path)
	if err != nil {
		return fmt.Errorf("read %s: %w", path, err)
	}
	updated, changed := replaceFstabEntry(string(original), entry)
	if !changed {
		return fmt.Errorf("mount entry not found: %s", entry.MountPoint)
	}

	backup := path + mountBackupSuffix
	if err := os.WriteFile(backup, original, 0600); err != nil {
		return fmt.Errorf("write backup: %w", err)
	}
	if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
		if restoreErr := os.WriteFile(path, original, 0644); restoreErr != nil {
			return fmt.Errorf("write %s: %v, restore failed: %w", path, err, restoreErr)
		}
		return fmt.Errorf("write %s: %w", path, err)
	}

	return nil
}

// replaceFstabEntry rewrites the first line with the exact mount point.
// Comments and all other lines stay in place.
func replaceFstabEntry(content string, entry MountEntry) (string, bool) {
	lines := strings.Split(content, "\n")
	changed := false

	for i, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed == "" || strings.HasPrefix(trimmed, "#") {
			continue
		}
		fields := strings.Fields(trimmed)
		if len(fields) >= 2 && fields[1] == entry.MountPoint {
			lines[i] = mountEntryLine(entry)
			changed = true
			break
		}
	}

	return strings.Join(lines, "\n"), changed
}

// findMountEntry returns the fstab entry for one checked mount point.
func findMountEntry(path, mountPoint string) (MountEntry, error) {
	entries, err := parseFstab(path)
	if err != nil {
		return MountEntry{}, err
	}
	for _, entry := range entries {
		if entry.MountPoint == mountPoint {
			return entry, nil
		}
	}

	return MountEntry{}, fmt.Errorf("mount entry not found: %s", mountPoint)
}

// ApplyMount mounts an entry that is already in fstab. The mount point, device
// and options are checked again before the mount command runs.
func ApplyMount(path, mountPoint string) error {
	if err := validateMountPoint(mountPoint); err != nil {
		return err
	}

	entry, err := findMountEntry(path, mountPoint)
	if err != nil {
		return err
	}
	if err := validateMount(entry); err != nil {
		return err
	}
	if err := os.MkdirAll(entry.MountPoint, 0755); err != nil {
		return fmt.Errorf("create mount point: %w", err)
	}

	options := entry.Options
	if options == "" {
		options = "defaults"
	}
	ctx, cancel := context.WithTimeout(context.Background(), mountCommandTimeout)
	defer cancel()

	cmd := exec.CommandContext(ctx, "mount", "-t", entry.FsType, "-o", options, entry.Device, entry.MountPoint)
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("mount %s: %s: %w", entry.MountPoint, strings.TrimSpace(string(out)), err)
	}

	return nil
}

// removeFstabEntry drops every line with the exact mount point. Comments and
// all other entries stay in place.
func removeFstabEntry(content, mountPoint string) (string, bool) {
	lines := strings.Split(content, "\n")
	kept := make([]string, 0, len(lines))
	removed := false

	for _, line := range lines {
		trimmed := strings.TrimSpace(line)
		if trimmed != "" && !strings.HasPrefix(trimmed, "#") {
			fields := strings.Fields(trimmed)
			if len(fields) >= 2 && fields[1] == mountPoint {
				removed = true
				continue
			}
		}
		kept = append(kept, line)
	}

	return strings.Join(kept, "\n"), removed
}

// RemoveMount takes one entry out of fstab and unmounts it when it is in use.
// The old fstab is kept as a backup next to the file.
func RemoveMount(path, mountPoint string) error {
	if err := validateMountPoint(mountPoint); err != nil {
		return err
	}
	if _, err := findMountEntry(path, mountPoint); err != nil {
		return err
	}

	original, err := os.ReadFile(path)
	if err != nil {
		return fmt.Errorf("read %s: %w", path, err)
	}
	updated, removed := removeFstabEntry(string(original), mountPoint)
	if !removed {
		return fmt.Errorf("mount entry not found: %s", mountPoint)
	}

	backup := path + mountBackupSuffix
	if err := os.WriteFile(backup, original, 0600); err != nil {
		return fmt.Errorf("write backup: %w", err)
	}
	if err := os.WriteFile(path, []byte(updated), 0644); err != nil {
		if restoreErr := os.WriteFile(path, original, 0644); restoreErr != nil {
			return fmt.Errorf("write %s: %v, restore failed: %w", path, err, restoreErr)
		}
		return fmt.Errorf("write %s: %w", path, err)
	}

	ctx, cancel := context.WithTimeout(context.Background(), mountCommandTimeout)
	defer cancel()
	out, unmountErr := exec.CommandContext(ctx, "umount", mountPoint).CombinedOutput()
	if unmountErr != nil && mountStillMounted(mountPoint) {
		return fmt.Errorf("entry removed from fstab but could not unmount %s: %s: %w", mountPoint, strings.TrimSpace(string(out)), unmountErr)
	}

	return nil
}

func mountStillMounted(mountPoint string) bool {
	content, err := os.ReadFile("/proc/mounts")
	if err != nil {
		return false
	}
	for _, line := range strings.Split(string(content), "\n") {
		fields := strings.Fields(line)
		if len(fields) >= 2 && fields[1] == mountPoint {
			return true
		}
	}

	return false
}

// RestoreMountBackup puts the exact saved fstab back. The backup is a copy
// made by this daemon before the last change, so no entry is rewritten.
func RestoreMountBackup(path string) error {
	backup := path + mountBackupSuffix
	content, err := os.ReadFile(backup)
	if err != nil {
		return fmt.Errorf("read backup: %w", err)
	}

	if err := os.WriteFile(path, content, 0644); err != nil {
		return fmt.Errorf("write %s: %w", path, err)
	}

	return nil
}
