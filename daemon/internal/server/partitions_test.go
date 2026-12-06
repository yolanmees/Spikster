package server

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestValidatePartitionDeviceRejectsUnsafeNames(t *testing.T) {
	for _, device := range []string{
		"/dev/sdb1", "/dev/sda; reboot", "/dev/sdb/../sda", "sdb", "/etc/passwd",
	} {
		if err := validatePartitionDevice(device); err == nil {
			t.Errorf("validatePartitionDevice(%q) returned no error", device)
		}
	}
}

func TestValidatePartitionDeviceAcceptsWholeDisk(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "sdb")
	if err := os.WriteFile(path, []byte(""), 0600); err != nil {
		t.Fatal(err)
	}
	// A fake regular file under /dev cannot pass the block device check, but
	// the name check itself must still accept a whole disk name.
	if !partitionDevicePattern.MatchString("/dev/sdb") {
		t.Fatal("whole disk name was rejected by the pattern")
	}
	if !partitionDevicePattern.MatchString("/dev/nvme0n1") {
		t.Fatal("nvme disk name was rejected by the pattern")
	}
	if partitionDevicePattern.MatchString("/dev/sdb1") {
		t.Fatal("partition name was accepted as a whole disk")
	}
}

func TestParsePartitionSize(t *testing.T) {
	cases := map[string]int64{
		"512M": 512,
		"10G":  10240,
		"1T":   1048576,
	}
	for input, want := range cases {
		got, err := parsePartitionSize(input)
		if err != nil || got != want {
			t.Errorf("parsePartitionSize(%q) = %d, %v, want %d", input, got, err, want)
		}
	}
	for _, input := range []string{"10", "10%", "10g", "sda", "-1G", "0G", "1G; reboot"} {
		if _, err := parsePartitionSize(input); err == nil {
			t.Errorf("parsePartitionSize(%q) returned no error", input)
		}
	}
}

func TestCreatePartitionNeedsConfirmationAndSafeInput(t *testing.T) {
	for _, tc := range []struct {
		name      string
		device    string
		start     string
		size      string
		confirmed bool
	}{
		{"no confirm", "/dev/sdb", "1M", "10G", false},
		{"bad device", "/dev/sdb1", "1M", "10G", true},
		{"shell in device", "/dev/sdb; reboot", "1M", "10G", true},
		{"bad start", "/dev/sdb", "start=1; reboot", "10G", true},
		{"bad size", "/dev/sdb", "1M", "10%; reboot", true},
	} {
		t.Run(tc.name, func(t *testing.T) {
			if err := CreatePartition(tc.device, tc.start, tc.size, tc.confirmed); err == nil {
				t.Fatal("CreatePartition() returned no error")
			}
		})
	}
}

func TestPartitionNameAppendsNumberForAllDiskTypes(t *testing.T) {
	cases := map[string]string{
		"/dev/sdb":     "/dev/sdb1",
		"/dev/nvme0n1": "/dev/nvme0n1p1",
		"/dev/mmcblk0": "/dev/mmcblk0p1",
	}
	for device, want := range cases {
		if got := partitionName(device); got != want {
			t.Errorf("partitionName(%q) = %q, want %q", device, got, want)
		}
	}
}

func TestDiskIsInUseParsesProcMounts(t *testing.T) {
	content := "/dev/sda1 / ext4 rw 0 0\n/dev/sdb1 /mnt/data ext4 rw 0 0\n"
	path := filepath.Join(t.TempDir(), "mounts")
	if err := os.WriteFile(path, []byte(content), 0600); err != nil {
		t.Fatal(err)
	}
	inUse, err := diskIsInUseFromFile(path, "/dev/sdb")
	if err != nil {
		t.Fatal(err)
	}
	if !inUse {
		t.Fatal("disk with a mounted partition was reported free")
	}
	inUse, err = diskIsInUseFromFile(path, "/dev/sdc")
	if err != nil {
		t.Fatal(err)
	}
	if inUse {
		t.Fatal("unused disk was reported in use")
	}
}

func TestReplaceFstabEntryKeepsOtherLines(t *testing.T) {
	content := "# fstab\nUUID=root / ext4 defaults 0 1\n/dev/sdb1 /mnt/data ext4 defaults 0 2\n"
	entry := MountEntry{Device: "/dev/sdc1", MountPoint: "/mnt/data", FsType: "xfs", Options: "rw"}
	updated, changed := replaceFstabEntry(content, entry)
	if !changed {
		t.Fatal("replaceFstabEntry() did not report a change")
	}
	if !strings.Contains(updated, "/dev/sdc1 /mnt/data xfs rw 0 2") {
		t.Fatalf("new entry missing: %s", updated)
	}
	if strings.Contains(updated, "/dev/sdb1") {
		t.Fatalf("old entry still present: %s", updated)
	}
	if !strings.Contains(updated, "# fstab") || !strings.Contains(updated, "UUID=root") {
		t.Fatalf("other lines were removed: %s", updated)
	}
}

func TestEditMountRejectsUnsafeAndUnknownEntries(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	original := "/dev/sdb1 /mnt/data ext4 defaults 0 2\n"
	if err := os.WriteFile(path, []byte(original), 0644); err != nil {
		t.Fatal(err)
	}

	bad := []MountEntry{
		{Device: "/dev/sda; reboot", MountPoint: "/mnt/data", FsType: "ext4"},
		{Device: "/dev/sdc1", MountPoint: "/etc", FsType: "ext4"},
		{Device: "/dev/sdc1", MountPoint: "/mnt/missing", FsType: "ext4"},
	}
	for _, entry := range bad {
		if err := EditMount(path, entry); err == nil {
			t.Errorf("EditMount(%+v) returned no error", entry)
		}
	}
	current, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	if string(current) != original {
		t.Fatalf("fstab changed on rejected input: %s", current)
	}
}

func TestEditMountWritesCheckedEntryAndKeepsBackup(t *testing.T) {
	dir := t.TempDir()
	path := filepath.Join(dir, "fstab")
	original := "UUID=root / ext4 defaults 0 1\n/dev/sdb1 /mnt/data ext4 defaults 0 2\n"
	if err := os.WriteFile(path, []byte(original), 0644); err != nil {
		t.Fatal(err)
	}

	entry := MountEntry{Device: "/dev/sdc1", MountPoint: "/mnt/data", FsType: "xfs", Options: "defaults,noatime"}
	if err := EditMount(path, entry); err != nil {
		t.Fatalf("EditMount() error = %v", err)
	}
	updated, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	if !strings.Contains(string(updated), "/dev/sdc1 /mnt/data xfs defaults,noatime 0 2") {
		t.Fatalf("fstab misses edited entry: %s", updated)
	}
	if strings.Contains(string(updated), "/dev/sdb1") {
		t.Fatalf("old entry still present: %s", updated)
	}
	backup, err := os.ReadFile(path + ".spikster-bak")
	if err != nil {
		t.Fatalf("no backup written: %v", err)
	}
	if string(backup) != original {
		t.Fatalf("backup = %q, want %q", backup, original)
	}
}
