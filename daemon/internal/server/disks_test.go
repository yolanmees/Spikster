package server

import (
	"encoding/json"
	"strings"
	"testing"
)

const diskTable = `Filesystem 1024-blocks     Used Available Capacity Mounted on
/dev/sda1 107374182400 53687091200 53687091200      50% /
tmpfs       2147483648            0 2147483648       0% /run
/dev/sdb1  214748364800 171798691840 42949672960      80% /mnt/space with spaces
bad row
/dev/sdc1 1073741824 1073741824 0 999% /mnt/bad
`

func TestParseDiskTable(t *testing.T) {
	disks := parseDiskTable(diskTable)
	if len(disks) != 3 {
		t.Fatalf("parseDiskTable() returned %d disks, want 3", len(disks))
	}

	root := disks[0]
	if root.Filesystem != "/dev/sda1" || root.MountPoint != "/" || root.SizeBytes != 107374182400 ||
		root.UsedBytes != 53687091200 || root.FreeBytes != 53687091200 || root.UsePercent != 50 {
		t.Errorf("first disk = %+v, want root with 50 percent use", root)
	}

	mount := disks[2]
	if mount.MountPoint != "/mnt/space with spaces" || mount.UsePercent != 80 {
		t.Errorf("third disk = %+v, want mount with spaces and 80 percent use", mount)
	}
}

func TestDiskListJSON(t *testing.T) {
	disks := parseDiskTable(diskTable)
	data, err := json.Marshal(DiskList{Disks: disks, Total: len(disks)})
	if err != nil {
		t.Fatalf("marshal disks: %v", err)
	}

	var payload DiskList
	if err := json.Unmarshal(data, &payload); err != nil {
		t.Fatalf("unmarshal disks: %v", err)
	}
	if payload.Total != 3 || len(payload.Disks) != 3 {
		t.Fatalf("payload has total %d and %d disks, want 3", payload.Total, len(payload.Disks))
	}
	if !strings.Contains(string(data), `"mount_point":"/"`) {
		t.Errorf("payload misses the root mount: %s", data)
	}
}
