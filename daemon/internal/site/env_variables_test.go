package site

import (
	"strings"
	"testing"
)

func TestParseEnvVariablesAcceptsValidList(t *testing.T) {
	vars, err := ParseEnvVariables(`[{"key":"APP_ENV","value":"production"},{"key":"API_TOKEN","value":"a b"}]`)
	if err != nil {
		t.Fatalf("ParseEnvVariables error = %v", err)
	}
	if len(vars) != 2 || vars[0].Key != "APP_ENV" || vars[1].Value != "a b" {
		t.Fatalf("unexpected variables: %+v", vars)
	}
}

func TestParseEnvVariablesRejectsUnsafeInput(t *testing.T) {
	raws := []string{
		`not json`,
		`[{"key":"app-env","value":"x"}]`,
		`[{"key":"A=1","value":"x"}]`,
		`[{"key":"TOKEN","value":"x"},{"key":"TOKEN","value":"y"}]`,
		`[{"key":"TOKEN","value":"one\ntwo"}]`,
	}
	for _, raw := range raws {
		if _, err := ParseEnvVariables(raw); err == nil {
			t.Errorf("ParseEnvVariables(%s) error = nil, want error", raw)
		}
	}
}

func TestEnvPathStaysInsideSite(t *testing.T) {
	path, err := envPath("webuser", "/public")
	if err != nil {
		t.Fatalf("envPath error = %v", err)
	}
	if path != "/home/webuser/web/public/.env" {
		t.Fatalf("envPath = %s", path)
	}

	plain, err := envPath("webuser", "")
	if err != nil || plain != "/home/webuser/web/.env" {
		t.Fatalf("envPath plain = %s, %v", plain, err)
	}

	for _, base := range []string{"../other", "public/../../etc", "bad\x00path"} {
		if _, err := envPath("webuser", base); err == nil {
			t.Errorf("envPath(%q) error = nil, want error", base)
		}
	}
	if _, err := envPath("bad;user", "/public"); err == nil {
		t.Error("envPath with bad username error = nil, want error")
	}
}

func TestEnvLineQuotesValue(t *testing.T) {
	got := envLine("TOKEN", "it's $VALUE")
	want := `TOKEN='it'\''s $VALUE'`
	if got != want {
		t.Fatalf("envLine = %q, want %q", got, want)
	}
}

func TestBuildEnvFileKeepsUnmanagedLines(t *testing.T) {
	existing := "DB_PASSWORD='secret'\n# spikster-env-start\nOLD='value'\n# spikster-env-end\n"
	vars := []EnvVariable{{Key: "APP_ENV", Value: "production"}}
	got := buildEnvFile(existing, vars)

	if !strings.Contains(got, "DB_PASSWORD='secret'") {
		t.Fatalf("unmanaged line lost:\n%s", got)
	}
	if strings.Contains(got, "OLD=") {
		t.Fatalf("old managed line still present:\n%s", got)
	}
	if !strings.Contains(got, "APP_ENV='production'") {
		t.Fatalf("new managed line missing:\n%s", got)
	}

	twice := buildEnvFile(got, vars)
	if twice != got {
		t.Fatalf("second build changed the file:\n%s", twice)
	}
}

func TestBuildEnvFileCanClearAllVariables(t *testing.T) {
	existing := "KEEP='yes'\n# spikster-env-start\nOLD='x'\n# spikster-env-end\n"
	got := buildEnvFile(existing, nil)
	if strings.Contains(got, "OLD=") || !strings.Contains(got, "KEEP='yes'") {
		t.Fatalf("clearing left wrong content:\n%s", got)
	}
}

func TestSetEnvVariablesRejectsBadInputBeforeWrite(t *testing.T) {
	tests := []struct {
		name string
		user string
		base string
		raw  string
		want string
	}{
		{"username", "bad;user", "", `[]`, "invalid username"},
		{"base path", "webuser", "../etc", `[]`, "invalid base path"},
		{"variables", "webuser", "", `[{"key":"BAD-KEY","value":"x"}]`, "invalid env name"},
	}
	for _, tt := range tests {
		err := SetEnvVariables(tt.user, tt.base, tt.raw)
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("SetEnvVariables(%s) error = %v, want %s", tt.name, err, tt.want)
		}
	}
}
