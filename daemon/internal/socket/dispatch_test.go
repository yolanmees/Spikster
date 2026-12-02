package socket

import (
	"strings"
	"testing"
)

func TestDispatchRejectsBadUsername(t *testing.T) {
	params := map[string]string{
		"username": "bad;user",
		"domain":   "example.com",
		"php":      "8.3",
		"command":  "id",
	}
	for _, action := range []string{"site.create", "site.delete", "site.php-settings", "site.nginx-config", "site.https-redirect", "site.maintenance", "site.suspend", "module.exec"} {
		_, err := dispatch(Request{Action: action, Params: params})
		if err == nil || !strings.Contains(err.Error(), "invalid username") {
			t.Errorf("dispatch(%s) error = %v, want invalid username", action, err)
		}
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
