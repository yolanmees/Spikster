package site

import (
	"strings"
	"testing"
)

const maintenanceVhost = `server {
    listen 80;
    server_name example.com;
    root /home/webuser/web/public;
}
`

func TestApplyMaintenanceModeAddsRuleToServerBlock(t *testing.T) {
	got, changed := applyMaintenanceMode(maintenanceVhost, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, maintenanceRule) {
		t.Fatalf("503 rule missing in config:\n%s", got)
	}
	if strings.Index(got, maintenanceRule) > strings.Index(got, "root /home") {
		t.Fatalf("503 rule must be above the root directive:\n%s", got)
	}
	if strings.Count(got, "server {") != strings.Count(maintenanceVhost, "server {") {
		t.Fatal("server block count changed")
	}
}

func TestApplyMaintenanceModeAddsRuleToTlsBlock(t *testing.T) {
	config := maintenanceVhost + `server {
    listen 443 ssl;
    server_name example.com;
    root /home/webuser/web/public;
}
`
	got, _ := applyMaintenanceMode(config, true)
	if strings.Count(got, maintenanceRule) != 2 {
		t.Fatalf("expected a 503 rule in both blocks, got %d:\n%s", strings.Count(got, maintenanceRule), got)
	}
}

func TestApplyMaintenanceModeIsIdempotent(t *testing.T) {
	once, _ := applyMaintenanceMode(maintenanceVhost, true)
	twice, changed := applyMaintenanceMode(once, true)
	if changed {
		t.Fatal("second enable should not change the config")
	}
	if twice != once {
		t.Fatalf("config changed on second enable:\n%s", twice)
	}
	if strings.Count(twice, maintenanceRule) != 1 {
		t.Fatalf("expected one 503 rule, got %d", strings.Count(twice, maintenanceRule))
	}
}

func TestApplyMaintenanceModeRemovesRule(t *testing.T) {
	enabled, _ := applyMaintenanceMode(maintenanceVhost, true)
	disabled, changed := applyMaintenanceMode(enabled, false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, maintenanceRule) || strings.Contains(disabled, maintenanceStart) {
		t.Fatalf("maintenance markers still present:\n%s", disabled)
	}
	if disabled != maintenanceVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyMaintenanceModeLeavesOtherDirectives(t *testing.T) {
	config := "server {\n    server_name example.com;\n    location / {\n        try_files $uri $uri/ =404;\n    }\n}\n"
	got, _ := applyMaintenanceMode(config, true)
	if !strings.Contains(got, "try_files $uri $uri/ =404;") {
		t.Fatalf("custom directive was lost:\n%s", got)
	}
}

func TestSetMaintenanceModeValidatesUsername(t *testing.T) {
	err := SetMaintenanceMode("bad;user", true)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
