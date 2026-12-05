package backup

import (
	"os"
	"path/filepath"
	"testing"
)

func TestChecksumHashesBackupFile(t *testing.T) {
	original := backupBase
	backupBase = t.TempDir()
	defer func() { backupBase = original }()

	path := filepath.Join(backupBase, "ste_test", "backup.tar.gz")
	if err := os.MkdirAll(filepath.Dir(path), 0750); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(path, []byte("backup data"), 0600); err != nil {
		t.Fatal(err)
	}

	got, err := Checksum(path)
	if err != nil {
		t.Fatalf("Checksum returned error: %v", err)
	}
	want := "d9c38b4a49e99d9a64a34bfec2d42ee152283003487e13460a1d6de6fb853473"
	if got != want {
		t.Fatalf("Checksum = %q, want %q", got, want)
	}
}

func TestChecksumRejectsUnsafePath(t *testing.T) {
	if _, err := Checksum("/etc/passwd"); err == nil {
		t.Fatal("Checksum accepted a path outside the backup directory")
	}
}
