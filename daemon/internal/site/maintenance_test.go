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
	got, changed := applyMaintenanceMode(maintenanceVhost, true, nil)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, maintenanceGuard) || !strings.Contains(got, maintenanceReturn) {
		t.Fatalf("503 rule missing in config:\n%s", got)
	}
	if strings.Index(got, maintenanceGuard) > strings.Index(got, "root /home") {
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
	got, _ := applyMaintenanceMode(config, true, nil)
	if strings.Count(got, maintenanceGuard) != 2 {
		t.Fatalf("expected a 503 rule in both blocks, got %d:\n%s", strings.Count(got, maintenanceGuard), got)
	}
}

func TestApplyMaintenanceModeIsIdempotent(t *testing.T) {
	once, _ := applyMaintenanceMode(maintenanceVhost, true, nil)
	twice, changed := applyMaintenanceMode(once, true, nil)
	if changed {
		t.Fatal("second enable should not change the config")
	}
	if twice != once {
		t.Fatalf("config changed on second enable:\n%s", twice)
	}
	if strings.Count(twice, maintenanceGuard) != 1 {
		t.Fatalf("expected one 503 rule, got %d:\n%s", strings.Count(twice, maintenanceGuard), twice)
	}
}

func TestApplyMaintenanceModeRemovesRule(t *testing.T) {
	enabled, _ := applyMaintenanceMode(maintenanceVhost, true, nil)
	disabled, changed := applyMaintenanceMode(enabled, false, nil)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, maintenanceGuard) || strings.Contains(disabled, maintenanceStart) {
		t.Fatalf("maintenance markers still present:\n%s", disabled)
	}
	if disabled != maintenanceVhost {
		t.Fatalf("config did not return to original:\n%s", disabled)
	}
}

func TestApplyMaintenanceModeLeavesOtherDirectives(t *testing.T) {
	config := "server {\n    server_name example.com;\n    location / {\n        try_files $uri $uri/ =404;\n    }\n}\n"
	got, _ := applyMaintenanceMode(config, true, nil)
	if !strings.Contains(got, "try_files $uri $uri/ =404;") {
		t.Fatalf("custom directive was lost:\n%s", got)
	}
}

func TestApplyMaintenanceModeAddsBypassRules(t *testing.T) {
	got, _ := applyMaintenanceMode(maintenanceVhost, true, []string{"203.0.113.10", "2001:db8::1"})
	if !strings.Contains(got, "if ($remote_addr = \"203.0.113.10\") {") {
		t.Fatalf("IPv4 bypass missing:\n%s", got)
	}
	if !strings.Contains(got, "if ($remote_addr = \"2001:db8::1\") {") {
		t.Fatalf("IPv6 bypass missing:\n%s", got)
	}
	if strings.Count(got, "set $spikster_maintenance_bypass 1;") != 2 {
		t.Fatalf("expected two bypass flags:\n%s", got)
	}
	if strings.Index(got, "set $spikster_maintenance_bypass 1;") > strings.Index(got, maintenanceGuard) {
		t.Fatalf("bypass flags must come before the 503 check:\n%s", got)
	}
}

func TestApplyMaintenanceModeReplacesBypassRules(t *testing.T) {
	first, _ := applyMaintenanceMode(maintenanceVhost, true, []string{"203.0.113.10"})
	second, changed := applyMaintenanceMode(first, true, []string{"198.51.100.4"})
	if !changed {
		t.Fatal("expected config to change when the bypass list changes")
	}
	if strings.Contains(second, "203.0.113.10") {
		t.Fatalf("old bypass IP still present:\n%s", second)
	}
	if strings.Count(second, "set $spikster_maintenance_bypass 1;") != 1 {
		t.Fatalf("expected one bypass flag:\n%s", second)
	}
	again, changed := applyMaintenanceMode(second, true, []string{"198.51.100.4"})
	if changed || again != second {
		t.Fatalf("same bypass list should be idempotent:\n%s", again)
	}
}

func TestParseBypassIps(t *testing.T) {
	ips, err := ParseBypassIps(" 2001:db8::1, 203.0.113.10 ,2001:db8::1, ")
	if err != nil {
		t.Fatalf("unexpected error: %v", err)
	}
	want := []string{"2001:db8::1", "203.0.113.10"}
	if len(ips) != len(want) {
		t.Fatalf("ips = %v, want %v", ips, want)
	}
	for i := range want {
		if ips[i] != want[i] {
			t.Fatalf("ips = %v, want %v", ips, want)
		}
	}

	empty, err := ParseBypassIps("")
	if err != nil || len(empty) != 0 {
		t.Fatalf("empty input = %v, %v; want empty list", empty, err)
	}
}

func TestParseBypassIpsRejectsInvalidIp(t *testing.T) {
	_, err := ParseBypassIps("203.0.113.999")
	if err == nil || !strings.Contains(err.Error(), "invalid maintenance bypass IP") {
		t.Fatalf("error = %v, want invalid bypass IP", err)
	}
}

func TestSetMaintenanceModeValidatesUsername(t *testing.T) {
	err := SetMaintenanceMode("bad;user", true, nil)
	if err == nil || !strings.Contains(err.Error(), "invalid username") {
		t.Fatalf("error = %v, want invalid username", err)
	}
}
