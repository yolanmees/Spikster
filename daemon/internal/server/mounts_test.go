package server

import (
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestValidateMountAcceptsSafeEntry(t *testing.T) {
	entry := MountEntry{
		Device:     "/dev/sdb1",
		MountPoint: "/mnt/backup",
		FsType:     "ext4",
		Options:    "defaults,noatime",
	}
	if err := validateMount(entry); err != nil {
		t.Fatalf("validateMount() error = %v", err)
	}
	if line := mountEntryLine(entry); line != "/dev/sdb1 /mnt/backup ext4 defaults,noatime 0 2" {
		t.Fatalf("mountEntryLine() = %q", line)
	}
}

func TestValidateMountRejectsUnsafeInput(t *testing.T) {
	cases := []struct {
		name  string
		entry MountEntry
	}{
		{"device with shell text", MountEntry{Device: "/dev/sda; reboot", MountPoint: "/mnt/data", FsType: "ext4"}},
		{"system mount point", MountEntry{Device: "/dev/sdb1", MountPoint: "/etc", FsType: "ext4"}},
		{"parent path", MountEntry{Device: "/dev/sdb1", MountPoint: "/mnt/../etc", FsType: "ext4"}},
		{"unknown file system", MountEntry{Device: "/dev/sdb1", MountPoint: "/mnt/data", FsType: "evil"}},
		{"unknown option", MountEntry{Device: "/dev/sdb1", MountPoint: "/mnt/data", FsType: "ext4", Options: "defaults,badthing"}},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			if err := validateMount(tc.entry); err == nil {
				t.Fatalf("validateMount(%+v) returned no error", tc.entry)
			}
		})
	}
}

func TestParseFstabSkipsCommentsAndShortLines(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	content := "# /etc/fstab\n\nUUID=abc / ext4 defaults 0 1\n/dev/sdb1 /mnt/data xfs rw,noatime 0 2\nshort line\n"
	if err := os.WriteFile(path, []byte(content), 0644); err != nil {
		t.Fatal(err)
	}

	entries, err := parseFstab(path)
	if err != nil {
		t.Fatalf("parseFstab() error = %v", err)
	}
	if len(entries) != 2 {
		t.Fatalf("parseFstab() returned %d entries, want 2", len(entries))
	}
	if entries[1].MountPoint != "/mnt/data" || entries[1].FsType != "xfs" {
		t.Fatalf("second entry = %+v", entries[1])
	}
}

func TestMountListJSON(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	if err := os.WriteFile(path, []byte("/dev/sdb1 /mnt/data ext4 defaults 0 2\n"), 0644); err != nil {
		t.Fatal(err)
	}

	out, err := MountListJSON(path)
	if err != nil {
		t.Fatalf("MountListJSON() error = %v", err)
	}
	var payload MountList
	if err := json.Unmarshal([]byte(out), &payload); err != nil {
		t.Fatalf("unmarshal payload: %v", err)
	}
	if payload.Total != 1 || len(payload.Mounts) != 1 || payload.Mounts[0].Device != "/dev/sdb1" {
		t.Fatalf("payload = %+v", payload)
	}
}

func TestAddMountWritesEntryAndKeepsBackup(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	original := "UUID=root / ext4 defaults 0 1\n"
	if err := os.WriteFile(path, []byte(original), 0644); err != nil {
		t.Fatal(err)
	}

	entry := MountEntry{Device: "/dev/sdb1", MountPoint: "/mnt/space", FsType: "ext4"}
	if err := AddMount(path, entry); err != nil {
		t.Fatalf("AddMount() error = %v", err)
	}

	updated, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	if !strings.Contains(string(updated), "/dev/sdb1 /mnt/space ext4 defaults 0 2") {
		t.Fatalf("fstab misses new entry: %s", updated)
	}
	backup, err := os.ReadFile(path + ".spikster-bak")
	if err != nil {
		t.Fatalf("no backup written: %v", err)
	}
	if string(backup) != original {
		t.Fatalf("backup = %q, want %q", backup, original)
	}
}

func TestAddMountRejectsDuplicateMountPoint(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	if err := os.WriteFile(path, []byte("/dev/sdb1 /mnt/data ext4 defaults 0 2\n"), 0644); err != nil {
		t.Fatal(err)
	}

	entry := MountEntry{Device: "/dev/sdc1", MountPoint: "/mnt/data", FsType: "ext4"}
	if err := AddMount(path, entry); err == nil {
		t.Fatal("AddMount() accepted a duplicate mount point")
	}
	updated, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	if strings.Contains(string(updated), "/dev/sdc1") {
		t.Fatalf("fstab changed on duplicate: %s", updated)
	}
}

func TestValidateMountPointRejectsSystemAndParentPaths(t *testing.T) {
	for _, point := range []string{"/etc", "/mnt/../etc", "/tmp/data", "/mnt/./data"} {
		if err := validateMountPoint(point); err == nil {
			t.Errorf("validateMountPoint(%q) returned no error", point)
		}
	}
	if err := validateMountPoint("/mnt/data/sub"); err != nil {
		t.Fatalf("validateMountPoint() error = %v", err)
	}
}

func TestRemoveFstabEntryKeepsCommentsAndOtherLines(t *testing.T) {
	content := "# fstab\nUUID=root / ext4 defaults 0 1\n/dev/sdb1 /mnt/data ext4 defaults 0 2\n"
	updated, removed := removeFstabEntry(content, "/mnt/data")
	if !removed {
		t.Fatal("removeFstabEntry() did not report a removal")
	}
	if strings.Contains(updated, "/mnt/data") {
		t.Fatalf("entry still present: %s", updated)
	}
	if !strings.Contains(updated, "# fstab") || !strings.Contains(updated, "UUID=root / ext4 defaults 0 1") {
		t.Fatalf("other lines were removed: %s", updated)
	}
}

func TestRemoveMountWritesFstabAndKeepsBackup(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	original := "UUID=root / ext4 defaults 0 1\n/dev/sdb1 /mnt/data ext4 defaults 0 2\n"
	if err := os.WriteFile(path, []byte(original), 0644); err != nil {
		t.Fatal(err)
	}

	if err := RemoveMount(path, "/mnt/data"); err != nil {
		t.Fatalf("RemoveMount() error = %v", err)
	}
	updated, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	if strings.Contains(string(updated), "/mnt/data") {
		t.Fatalf("fstab still has the entry: %s", updated)
	}
	backup, err := os.ReadFile(path + ".spikster-bak")
	if err != nil {
		t.Fatalf("no backup written: %v", err)
	}
	if string(backup) != original {
		t.Fatalf("backup = %q, want %q", backup, original)
	}
}

func TestRemoveMountRejectsUnsafeMountPointAndUnknownEntry(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	content := "/dev/sdb1 /mnt/data ext4 defaults 0 2\n"
	if err := os.WriteFile(path, []byte(content), 0644); err != nil {
		t.Fatal(err)
	}

	for _, point := range []string{"/etc", "/mnt/missing"} {
		if err := RemoveMount(path, point); err == nil {
			t.Errorf("RemoveMount(%q) returned no error", point)
		}
	}
	updated, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	if string(updated) != content {
		t.Fatalf("fstab changed on rejected input: %s", updated)
	}
}

func TestApplyMountRejectsUnknownOrUnsafeEntry(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	if err := os.WriteFile(path, []byte("/dev/sdb1 /mnt/data ext4 defaults 0 2\n"), 0644); err != nil {
		t.Fatal(err)
	}

	for _, point := range []string{"/etc", "/mnt/missing"} {
		if err := ApplyMount(path, point); err == nil {
			t.Errorf("ApplyMount(%q) returned no error", point)
		}
	}
}

func TestRestoreMountBackupWritesSavedFstab(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	original := "UUID=root / ext4 errors=remount-ro 0 1\n/dev/sdb1 /mnt/data ext4 defaults 0 2\n"
	if err := os.WriteFile(path, []byte("changed\n"), 0644); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(path+".spikster-bak", []byte(original), 0600); err != nil {
		t.Fatal(err)
	}

	if err := RestoreMountBackup(path); err != nil {
		t.Fatalf("RestoreMountBackup() error = %v", err)
	}
	restored, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	if string(restored) != original {
		t.Fatalf("restored fstab = %q, want %q", restored, original)
	}
}

func TestRestoreMountBackupWithoutBackupFails(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	if err := RestoreMountBackup(path); err == nil {
		t.Fatal("RestoreMountBackup() accepted a missing backup")
	}
}

func TestMountListJSONReportsBackupAvailability(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	if err := os.WriteFile(path, []byte("/dev/sdb1 /mnt/data ext4 defaults 0 2\n"), 0644); err != nil {
		t.Fatal(err)
	}

	out, err := MountListJSON(path)
	if err != nil {
		t.Fatal(err)
	}
	var payload MountList
	if err := json.Unmarshal([]byte(out), &payload); err != nil {
		t.Fatal(err)
	}
	if payload.BackupAvailable {
		t.Fatal("backup reported before one was written")
	}
	if err := os.WriteFile(path+".spikster-bak", []byte("old\n"), 0600); err != nil {
		t.Fatal(err)
	}
	out, err = MountListJSON(path)
	if err != nil {
		t.Fatal(err)
	}
	payload = MountList{}
	if err := json.Unmarshal([]byte(out), &payload); err != nil {
		t.Fatal(err)
	}
	if !payload.BackupAvailable {
		t.Fatal("backup not reported after it was written")
	}
}
