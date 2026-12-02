package socket

import (
	"strings"
	"testing"
)

func TestDispatchRejectsBadUsername(t *testing.T) {
	params := map[string]string{
		"username":  "bad;user",
		"domain":    "example.com",
		"php":       "8.3",
		"command":   "id",
		"pages":     `{}`,
		"redirects": `[]`,
	}
	for _, action := range []string{"site.create", "site.delete", "site.clone", "site.php-settings", "site.nginx-config", "site.https-redirect", "site.maintenance", "site.suspend", "site.error-pages", "site.redirects", "module.exec"} {
		_, err := dispatch(Request{Action: action, Params: params})
		if err == nil || !strings.Contains(err.Error(), "invalid username") {
			t.Errorf("dispatch(%s) error = %v, want invalid username", action, err)
		}
	}
}

func TestDispatchRejectsBadMaintenanceBypassIp(t *testing.T) {
	params := map[string]string{
		"username":   "webuser",
		"enabled":    "true",
		"bypass_ips": "203.0.113.999",
	}
	_, err := dispatch(Request{Action: "site.maintenance", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid maintenance bypass IP") {
		t.Errorf("dispatch(site.maintenance) error = %v, want invalid bypass IP", err)
	}
}

func TestDispatchRejectsBadErrorPageStatus(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"pages":    `{"403":"not allowed"}`,
	}
	_, err := dispatch(Request{Action: "site.error-pages", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid error page status") {
		t.Errorf("dispatch(site.error-pages) error = %v, want invalid status", err)
	}
}

func TestDispatchRejectsBadRedirect(t *testing.T) {
	params := map[string]string{
		"username":  "webuser",
		"redirects": `[{"source":"/old; return 200","target":"/new","type":301}]`,
	}
	_, err := dispatch(Request{Action: "site.redirects", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid redirect source") {
		t.Errorf("dispatch(site.redirects) error = %v, want invalid source", err)
	}
}

func TestDispatchRejectsBadDomain(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"domain":   "bad;domain",
		"php":      "8.3",
	}
	_, err := dispatch(Request{Action: "alias.create", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid domain") {
		t.Errorf("dispatch(alias.create) error = %v, want invalid domain", err)
	}
}
