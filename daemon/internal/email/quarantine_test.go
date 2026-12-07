package email

import (
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func withQuarantineDir(t *testing.T) string {
	t.Helper()
	dir := t.TempDir()
	t.Setenv("SPIKSTER_QUARANTINE_DIR", dir)
	return dir
}

const quarantineSample = "From: Spam Sender <spam@spam.test>\r\n" +
	"Subject: Special offer\r\n" +
	"X-Spam-Score: 8.4\r\n" +
	"X-Spam-Report: BAYES_99,SPF_FAIL\r\n" +
	"\r\n" +
	"Body for example.test\r\n"

func TestQuarantineListParsesAndFilters(t *testing.T) {
	dir := withQuarantineDir(t)
	if err := os.WriteFile(filepath.Join(dir, "SPAM001.eml"), []byte(quarantineSample), 0644); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(dir, "SPAM002.eml"), []byte("Subject: Other\n"), 0644); err != nil {
		t.Fatal(err)
	}

	out, err := QuarantineList("example.test", "")
	if err != nil {
		t.Fatal(err)
	}
	if out != "[]" {
		t.Fatalf("list without matching domain = %s, want []", out)
	}

	old := time.Now().Add(-time.Hour)
	if err := os.Chtimes(filepath.Join(dir, "SPAM002.eml"), old, old); err != nil {
		t.Fatal(err)
	}

	out, err = QuarantineList("spam.test", "offer")
	if err != nil {
		t.Fatal(err)
	}
	var items []QuarantineItem
	if err := json.Unmarshal([]byte(out), &items); err != nil {
		t.Fatal(err)
	}
	if len(items) != 1 || items[0].ID != "SPAM001.eml" {
		t.Fatalf("filtered items = %+v, want SPAM001.eml", items)
	}
	if items[0].Sender != "Spam Sender <spam@spam.test>" || items[0].Subject != "Special offer" ||
		items[0].Score != "8.4" || !strings.Contains(items[0].Reason, "BAYES_99") {
		t.Errorf("parsed item = %+v", items[0])
	}
	if items[0].Created == "" || items[0].Size == 0 {
		t.Errorf("missing created or size: %+v", items[0])
	}
}

func TestQuarantineListRejectsBadDomain(t *testing.T) {
	withQuarantineDir(t)
	if _, err := QuarantineList("example.test; cat /etc/passwd", ""); err == nil {
		t.Error("QuarantineList accepted unsafe domain")
	}
}

func TestQuarantineIDValidation(t *testing.T) {
	for _, id := range []string{"", ".", "..", "../escape", "a/b", "bad;id", "bad\nid", strings.Repeat("a", 129)} {
		if ValidQuarantineID(id) {
			t.Errorf("ValidQuarantineID(%q) = true, want false", id)
		}
	}
	for _, id := range []string{"SPAM001.eml", "msg_1-2.eml"} {
		if !ValidQuarantineID(id) {
			t.Errorf("ValidQuarantineID(%q) = false, want true", id)
		}
	}
}

func TestQuarantineReleaseAndDeleteRejectBadIDs(t *testing.T) {
	withQuarantineDir(t)
	for _, id := range []string{"../SPAM001.eml", "bad;id", ""} {
		if err := QuarantineRelease(id); err == nil || !strings.Contains(err.Error(), "invalid quarantine ID") {
			t.Errorf("QuarantineRelease(%q) error = %v", id, err)
		}
		if err := QuarantineDelete(id); err == nil || !strings.Contains(err.Error(), "invalid quarantine ID") {
			t.Errorf("QuarantineDelete(%q) error = %v", id, err)
		}
		if _, err := QuarantineView(id); err == nil || !strings.Contains(err.Error(), "invalid quarantine ID") {
			t.Errorf("QuarantineView(%q) error = %v", id, err)
		}
	}
}

func TestQuarantineDeleteRemovesOnlyNamedFile(t *testing.T) {
	dir := withQuarantineDir(t)
	target := filepath.Join(dir, "SPAM001.eml")
	other := filepath.Join(dir, "SPAM002.eml")
	for _, path := range []string{target, other} {
		if err := os.WriteFile(path, []byte(quarantineSample), 0644); err != nil {
			t.Fatal(err)
		}
	}
	view, err := QuarantineView("SPAM001.eml")
	if err != nil || !strings.Contains(view, "Special offer") {
		t.Fatalf("QuarantineView = %q, %v", view, err)
	}
	if err := QuarantineDelete("SPAM001.eml"); err != nil {
		t.Fatal(err)
	}
	if _, err := os.Stat(target); !os.IsNotExist(err) {
		t.Errorf("deleted file still present: %v", err)
	}
	if _, err := os.Stat(other); err != nil {
		t.Errorf("other file was removed: %v", err)
	}
}
