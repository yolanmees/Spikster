package site

import (
	"strings"
	"testing"
)

func TestApplyOpcacheAddsBlock(t *testing.T) {
	config := "[webuser]\npm = ondemand\nrequest_terminate_timeout = 300\n"
	got, changed := applyOpcache(config, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if !strings.Contains(got, "php_admin_value[opcache.enable] = 1") {
		t.Fatalf("no OPcache switch in pool:\n%s", got)
	}
	if !strings.Contains(got, "php_admin_value[opcache.validate_timestamps] = 1") {
		t.Fatalf("no timestamp check in pool:\n%s", got)
	}
	if strings.Count(got, opcacheStart) != 1 || strings.Count(got, opcacheEnd) != 1 {
		t.Fatalf("expected one marked block:\n%s", got)
	}
}

func TestApplyOpcacheIsIdempotent(t *testing.T) {
	config := "[webuser]\npm = ondemand\n"
	once, _ := applyOpcache(config, true)
	twice, changed := applyOpcache(once, true)
	if changed || twice != once {
		t.Fatalf("second save changed the pool:\n%s", twice)
	}
}

func TestApplyOpcacheRemovesBlock(t *testing.T) {
	config := "[webuser]\npm = ondemand\n"
	enabled, _ := applyOpcache(config, true)
	disabled, changed := applyOpcache(enabled, false)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(disabled, opcacheStart) || strings.Contains(disabled, "opcache.enable") {
		t.Fatalf("OPcache block still present:\n%s", disabled)
	}
	if disabled != config {
		t.Fatalf("original pool was not restored:\n%s", disabled)
	}
}

func TestApplyOpcacheReplacesOldBlock(t *testing.T) {
	config := "[webuser]\n" + opcacheStart + "\nphp_admin_value[opcache.enable] = 0\n" + opcacheEnd + "\npm = ondemand\n"
	got, changed := applyOpcache(config, true)
	if !changed {
		t.Fatal("expected config to change")
	}
	if strings.Contains(got, "opcache.enable] = 0") {
		t.Fatalf("old switch is still present:\n%s", got)
	}
	if strings.Count(got, opcacheStart) != 1 {
		t.Fatalf("expected one marked block:\n%s", got)
	}
}
