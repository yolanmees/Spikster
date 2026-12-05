package wordpress

import (
	"reflect"
	"strings"
	"testing"
)

func TestReplaceDBNameChangesOnlyTheDatabaseConstant(t *testing.T) {
	config := []byte("define('DB_NAME', 'wp_prod');\ndefine('DB_USER', 'wp_user');\ndefine('DB_PASSWORD', 'secret');\n")

	out, err := replaceDBName(config, "wp_stg_ab12")
	if err != nil {
		t.Fatalf("replaceDBName returned an error: %v", err)
	}
	if !strings.Contains(string(out), "define('DB_NAME', 'wp_stg_ab12');") {
		t.Fatalf("DB_NAME was not replaced: %s", out)
	}
	if strings.Contains(string(out), "wp_prod") {
		t.Fatalf("old database name is still present: %s", out)
	}
	if !strings.Contains(string(out), "define('DB_USER', 'wp_user');") {
		t.Fatalf("unrelated config line changed: %s", out)
	}
}

func TestReplaceDBNameRejectsUnsafeInputAndMissingConstant(t *testing.T) {
	config := []byte("define('DB_NAME', 'wp_prod');\n")

	if _, err := replaceDBName(config, "wp;DROP DATABASE"); err == nil {
		t.Fatal("expected an unsafe database name to be rejected")
	}
	if _, err := replaceDBName([]byte("define('DB_USER', 'u');\n"), "wp_stg_1"); err == nil {
		t.Fatal("expected a missing DB_NAME to be rejected")
	}
	if _, err := replaceDBName([]byte("define('DB_NAME','a');\ndefine('DB_NAME','b');\n"), "wp_stg_1"); err == nil {
		t.Fatal("expected duplicate DB_NAME entries to be rejected")
	}
}

func TestParseStagingPartsAllowsOnlyKnownParts(t *testing.T) {
	parts, err := parseStagingParts("uploads, DATABASE,uploads,themes,plugins")
	if err != nil {
		t.Fatalf("parseStagingParts returned an error: %v", err)
	}
	if !reflect.DeepEqual(parts, []string{"database", "plugins", "themes", "uploads"}) {
		t.Fatalf("unexpected parts: %v", parts)
	}

	if _, err := parseStagingParts("mu-plugins"); err == nil {
		t.Fatal("expected an unknown part to be rejected")
	}
	if _, err := parseStagingParts(""); err == nil {
		t.Fatal("expected an empty selection to be rejected")
	}
}

func TestValidateStagingPathStaysInsideTheSiteHome(t *testing.T) {
	if err := validateStagingPath("siteuser", "/home/siteuser/site/staging-example"); err != nil {
		t.Fatalf("valid staging path was rejected: %v", err)
	}
	if err := validateStagingPath("siteuser", "/home/otheruser/site/staging-example"); err == nil {
		t.Fatal("expected another user's path to be rejected")
	}
	if err := validateStagingPath("siteuser", "/etc/wordpress"); err == nil {
		t.Fatal("expected a path outside /home to be rejected")
	}
}
