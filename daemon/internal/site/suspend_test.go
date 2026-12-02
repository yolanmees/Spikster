package site

import (
	"strings"
	"testing"
)

const suspendVhost = `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
}
`

func TestApplySuspensionAddsRuleToServerBlock(t *testing.T) {
	got, changed := applySuspension(suspendVhost, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, suspendRule) {
		t.Fatalf("suspended page rule missing in config:\n%s", got)
	}
	if strings.Index(got, suspendRule) > strings.Index(got, "server_name") {
		t.Fatalf("suspend rule must be above server_name:\n%s", got)
	}
	if strings.Count(got, "server {") != strings.Count(suspendVhost, "server {") {
		t.Fatal("server block count changed")
	}
}

func TestApplySuspensionAddsRuleToTlsBlock(t *testing.T) {
	config := suspendVhost + `server {
    listen 443 ssl;
    server_name example.com;
    root /home/webuser/web/public;
}
`
	got, _ := applySuspension(config, true)
	if strings.Count(got, suspendRule) != 2 {
		t.Fatalf("expected a rule in both blocks, got %d:\n%s", strings.Count(got, suspendRule), got)
	}
}

func TestApplySuspensionIsIdempotent(t *testing.T) {
	once, _ := applySuspension(suspendVhost, true)
	twice, changed := applySuspension(once, true)
	if changed {
		t.Fatal("second suspend should not change the config")
	}
	if twice != once {
		t.Fatalf("config changed on second suspend:\n%s", twice)
	}
	if strings.Count(twice, suspendRule) != 1 {
		t.Fatalf("expected one rule, got %d", strings.Count(twice, suspendRule))
	}
}

func TestApplySuspensionRemovesRule(t *testing.T) {
	enabled, _ := applySuspension(suspendVhost, true)
	disabled, changed := applySuspension(enabled, false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if disabled != suspendVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplySuspensionRunsBeforeMaintenanceRule(t *testing.T) {
	maintained, _ := applyMaintenanceMode(suspendVhost, true, nil)
	got, _ := applySuspension(maintained, true)
	if strings.Index(got, suspendRule) > strings.Index(got, maintenanceGuard) {
		t.Fatalf("suspend rule must win over maintenance rule:\n%s", got)
	}
	if !strings.Contains(got, maintenanceGuard) {
		t.Fatalf("maintenance rule was lost:\n%s", got)
	}
}

func TestApplySuspensionLeavesOtherDirectives(t *testing.T) {
	config := "server {\n    server_name example.com;\n    location / {\n        try_files $uri $uri/ =404;\n    }\n}\n"
	got, _ := applySuspension(config, true)
	if !strings.Contains(got, "try_files $uri $uri/ =404;") {
		t.Fatalf("custom directive was lost:\n%s", got)
	}
}

func TestSetSuspendedValidatesUsername(t *testing.T) {
	err := SetSuspended("bad;user", true)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
