package backup

import "testing"

func TestRestoreFlags(t *testing.T) {
	tests := []struct {
		name         string
		params       map[string]string
		wantFiles    bool
		wantDatabase bool
	}{
		{"defaults to both parts", map[string]string{}, true, true},
		{"database only", map[string]string{"restore_files": "0", "restore_database": "1"}, false, true},
		{"files only", map[string]string{"restore_files": "true", "restore_database": "false"}, true, false},
		{"bad values keep both parts", map[string]string{"restore_files": "maybe", "restore_database": "no"}, true, true},
	}

	for _, test := range tests {
		t.Run(test.name, func(t *testing.T) {
			files, database := RestoreFlags(test.params)
			if files != test.wantFiles || database != test.wantDatabase {
				t.Fatalf("RestoreFlags(%v) = (%t, %t), want (%t, %t)",
					test.params, files, database, test.wantFiles, test.wantDatabase)
			}
		})
	}
}

func TestRestoreRejectsEmptySelection(t *testing.T) {
	err := Restore(RestoreRequest{
		ArchivePath: "/tmp/does-not-matter.tar.gz",
		SiteRoot:    "/home/site/web",
	})
	if err == nil {
		t.Fatal("Restore with no parts selected should fail")
	}
}
