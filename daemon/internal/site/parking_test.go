package site

import (
	"errors"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func useParkingTempDirs(t *testing.T) (string, string, string) {
	t.Helper()

	base := t.TempDir()
	available := filepath.Join(base, "sites-available")
	enabled := filepath.Join(base, "sites-enabled")
	root := filepath.Join(base, "parking")
	for _, dir := range []string{available, enabled} {
		if err := os.MkdirAll(dir, 0755); err != nil {
			t.Fatalf("make %s: %v", dir, err)
		}
	}

	oldAvailable, oldEnabled, oldRoot, oldReload := parkingAvailableDir, parkingEnabledDir, parkingRootDir, parkingReload
	parkingAvailableDir, parkingEnabledDir, parkingRootDir = available, enabled, root
	parkingReload = func() error { return nil }
	t.Cleanup(func() {
		parkingAvailableDir, parkingEnabledDir, parkingRootDir, parkingReload = oldAvailable, oldEnabled, oldRoot, oldReload
	})

	return available, enabled, root
}

func TestParkingConfigNameIsSafeFileName(t *testing.T) {
	got := parkingConfigName("My.Example.COM")
	want := "parking_my_example_com"
	if got != want {
		t.Errorf("parkingConfigName = %q, want %q", got, want)
	}
}

func TestRenderParkingConfigHasStaticVhost(t *testing.T) {
	config, err := renderParkingConfig("parked.example.com")
	if err != nil {
		t.Fatalf("renderParkingConfig: %v", err)
	}
	for _, want := range []string{
		"server_name parked.example.com;",
		"listen 80;",
		"root /var/www/spikster/parking/parking_parked_example_com;",
		"try_files $uri $uri/ =404;",
	} {
		if !strings.Contains(config, want) {
			t.Errorf("config missing %q:\n%s", want, config)
		}
	}
	if strings.Contains(config, "fastcgi_pass") {
		t.Errorf("parking vhost must not run PHP:\n%s", config)
	}
}

func TestRenderParkingPageShowsDomain(t *testing.T) {
	page, err := renderParkingPage("parked.example.com")
	if err != nil {
		t.Fatalf("renderParkingPage: %v", err)
	}
	if !strings.Contains(page, "parked.example.com is parked") {
		t.Errorf("page does not show the domain:\n%s", page)
	}
}

func TestCreateParkingWritesPageAndVhost(t *testing.T) {
	available, enabled, root := useParkingTempDirs(t)

	if err := CreateParking("parked.example.com"); err != nil {
		t.Fatalf("CreateParking: %v", err)
	}

	configPath := filepath.Join(available, "parking_parked_example_com.conf")
	config, err := os.ReadFile(configPath)
	if err != nil {
		t.Fatalf("read config: %v", err)
	}
	if !strings.Contains(string(config), "server_name parked.example.com;") {
		t.Errorf("bad config:\n%s", config)
	}

	target, err := os.Readlink(filepath.Join(enabled, "parking_parked_example_com.conf"))
	if err != nil {
		t.Fatalf("read symlink: %v", err)
	}
	if target != configPath {
		t.Errorf("symlink target = %q, want %q", target, configPath)
	}

	page, err := os.ReadFile(filepath.Join(root, "parking_parked_example_com", "index.html"))
	if err != nil {
		t.Fatalf("read page: %v", err)
	}
	if !strings.Contains(string(page), "parked.example.com is parked") {
		t.Errorf("bad page:\n%s", page)
	}
}

func TestCreateParkingRejectsUnsafeDomain(t *testing.T) {
	available, enabled, root := useParkingTempDirs(t)

	if err := CreateParking("bad;domain"); err == nil || !strings.Contains(err.Error(), "invalid domain") {
		t.Fatalf("CreateParking error = %v, want invalid domain", err)
	}
	if entries, err := os.ReadDir(available); err != nil || len(entries) != 0 {
		t.Errorf("unsafe domain wrote config: entries=%v err=%v", entries, err)
	}
	if entries, err := os.ReadDir(enabled); err != nil || len(entries) != 0 {
		t.Errorf("unsafe domain enabled vhost: entries=%v err=%v", entries, err)
	}
	if entries, err := os.ReadDir(root); err == nil && len(entries) != 0 {
		t.Errorf("unsafe domain wrote page dir: entries=%v", entries)
	}
}

func TestCreateParkingRollsBackWhenReloadFails(t *testing.T) {
	available, enabled, _ := useParkingTempDirs(t)
	parkingReload = func() error { return errors.New("reload failed") }

	if err := CreateParking("rollback.example.com"); err == nil || !strings.Contains(err.Error(), "reload failed") {
		t.Fatalf("CreateParking error = %v, want reload failed", err)
	}
	if _, err := os.Stat(filepath.Join(available, "parking_rollback_example_com.conf")); !os.IsNotExist(err) {
		t.Errorf("config left after failed reload: %v", err)
	}
	if _, err := os.Stat(filepath.Join(enabled, "parking_rollback_example_com.conf")); !os.IsNotExist(err) {
		t.Errorf("vhost left after failed reload: %v", err)
	}
}

func TestDeleteParkingRemovesVhostAndIsSafeToRepeat(t *testing.T) {
	available, enabled, _ := useParkingTempDirs(t)

	if err := CreateParking("gone.example.com"); err != nil {
		t.Fatalf("CreateParking: %v", err)
	}
	if err := DeleteParking("gone.example.com"); err != nil {
		t.Fatalf("DeleteParking: %v", err)
	}
	for _, path := range []string{
		filepath.Join(available, "parking_gone_example_com.conf"),
		filepath.Join(enabled, "parking_gone_example_com.conf"),
	} {
		if _, err := os.Stat(path); !os.IsNotExist(err) {
			t.Errorf("file still present: %s (%v)", path, err)
		}
	}
	if err := DeleteParking("gone.example.com"); err != nil {
		t.Errorf("second DeleteParking: %v", err)
	}
}

func TestDeleteParkingRejectsUnsafeDomain(t *testing.T) {
	useParkingTempDirs(t)

	if err := DeleteParking("bad;domain"); err == nil || !strings.Contains(err.Error(), "invalid domain") {
		t.Fatalf("DeleteParking error = %v, want invalid domain", err)
	}
}
