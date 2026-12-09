package socket

import (
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestDispatchSecurityUpdates(t *testing.T) {
	dir := t.TempDir()
	fakeApt := "#!/bin/sh\nprintf '%s\\n' 'Listing... Done' 'openssl/jammy-updates,jammy-security 3.0.2-0ubuntu1.19 amd64 [upgradable from: 3.0.2-0ubuntu1.18]'\n"
	if err := os.WriteFile(filepath.Join(dir, "apt"), []byte(fakeApt), 0o755); err != nil {
		t.Fatalf("write fake apt: %v", err)
	}
	t.Setenv("PATH", dir)

	out, err := dispatch(Request{Action: "server.security-updates"})
	if err != nil {
		t.Fatalf("dispatch(server.security-updates) error = %v", err)
	}

	var payload struct {
		Updates []struct {
			Package  string `json:"package"`
			Security bool   `json:"security"`
		} `json:"updates"`
		SecurityCount int `json:"security_count"`
	}
	if err := json.Unmarshal([]byte(out), &payload); err != nil {
		t.Fatalf("unmarshal dispatch output %q: %v", out, err)
	}
	if payload.SecurityCount != 1 || len(payload.Updates) != 1 || payload.Updates[0].Package != "openssl" || !payload.Updates[0].Security {
		t.Errorf("dispatch output = %s, want one security update for openssl", out)
	}
}

func TestDispatchRejectsBadUsername(t *testing.T) {
	params := map[string]string{
		"username":    "bad;user",
		"domain":      "example.com",
		"php":         "8.3",
		"command":     "id",
		"certificate": "junk",
		"chain":       "junk",
		"private_key": "junk",
		"pages":       `{}`,
		"redirects":   `[]`,
		"days":        "30",
		"ttl":         "300",
		"host":        "example.com",
		"port":        "8123",
		"variables":   `[]`,
		"action":      "install",
		"path":        "/home/webuser/example.com",
		"session_id":  "0123456789abcdef0123456789abcdef",
	}
	for _, action := range []string{"site.create", "site.delete", "site.clone", "site.ssl", "site.ssl-replace", "site.ssl-revoke", "site.ssl-wildcard", "site.ssl-custom", "site.php-settings", "site.opcache", "site.php-reload", "site.nginx-config", "site.https-redirect", "site.hsts", "site.min-tls", "site.canonical-host", "site.waf-filter", "site.preview", "site.maintenance", "site.suspend", "site.error-pages", "site.redirects", "site.bandwidth", "site.proxy-headers", "site.http2", "site.http3", "site.compression", "site.pagecache", "site.env-vars", "site.composer", "site.exec-pty", "site.pty-start", "site.pty-write", "site.pty-read", "site.pty-stop", "module.exec"} {
		_, err := dispatch(Request{Action: action, Params: params})
		if err == nil || !strings.Contains(err.Error(), "invalid username") {
			t.Errorf("dispatch(%s) error = %v, want invalid username", action, err)
		}
	}
}

func TestDispatchRejectsUnlistedPTYCommands(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"path":     "/home/webuser/example.com",
		"command":  "id; rm -rf /",
	}
	_, err := dispatch(Request{Action: "site.exec-pty", Params: params})
	if err == nil || !strings.Contains(err.Error(), "not allowed") {
		t.Fatalf("dispatch(site.exec-pty) error = %v, want command not allowed", err)
	}
}

func TestDispatchRejectsPTYPathOutsideTheSite(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"path":     "/home/webuser/example.com/../../etc",
		"command":  "pwd",
	}
	_, err := dispatch(Request{Action: "site.exec-pty", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid terminal path") {
		t.Fatalf("dispatch(site.exec-pty) error = %v, want invalid terminal path", err)
	}
}

func TestDispatchRejectsUnlistedInteractivePTYCommand(t *testing.T) {
	params := map[string]string{
		"username":   "webuser",
		"session_id": "0123456789abcdef0123456789abcdef",
		"command":    "pwd; id",
	}
	_, err := dispatch(Request{Action: "site.pty-write", Params: params})
	if err == nil || !strings.Contains(err.Error(), "not allowed") {
		t.Fatalf("dispatch(site.pty-write) error = %v, want command not allowed", err)
	}
}

func TestDispatchRejectsUnknownInteractivePTYSession(t *testing.T) {
	for _, action := range []string{"site.pty-write", "site.pty-read", "site.pty-stop"} {
		params := map[string]string{
			"username":   "webuser",
			"session_id": "not-a-session-id",
			"command":    "pwd",
		}
		_, err := dispatch(Request{Action: action, Params: params})
		if err == nil || !strings.Contains(err.Error(), "terminal session not found") {
			t.Errorf("dispatch(%s) error = %v, want terminal session not found", action, err)
		}
	}
}

func TestDispatchRejectsBadComposerAction(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"action":   "install; rm -rf /",
	}
	_, err := dispatch(Request{Action: "site.composer", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid composer action") {
		t.Fatalf("dispatch(site.composer) error = %v, want invalid composer action", err)
	}
}

func TestDispatchRejectsBadNodeAppInput(t *testing.T) {
	tests := []struct {
		name   string
		params map[string]string
		want   string
	}{
		{"username", map[string]string{"username": "bad;user", "action": "start", "script": "app.js", "port": "3000"}, "invalid username"},
		{"action", map[string]string{"username": "webuser", "action": "restart", "script": "app.js", "port": "3000"}, "invalid node action"},
		{"script", map[string]string{"username": "webuser", "action": "start", "script": "app'; id; #", "port": "3000"}, "invalid node script"},
		{"port", map[string]string{"username": "webuser", "action": "start", "script": "app.js", "port": "80"}, "invalid node port"},
	}
	for _, tt := range tests {
		_, err := dispatch(Request{Action: "site.node-app", Params: tt.params})
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestDispatchRejectsBadPythonAppInput(t *testing.T) {
	tests := []struct {
		name   string
		params map[string]string
		want   string
	}{
		{"username", map[string]string{"username": "bad;user", "action": "start", "script": "app.py", "port": "8000"}, "invalid username"},
		{"action", map[string]string{"username": "webuser", "action": "restart", "script": "app.py", "port": "8000"}, "invalid python action"},
		{"script", map[string]string{"username": "webuser", "action": "start", "script": "app'; id; #", "port": "8000"}, "invalid python script"},
		{"port", map[string]string{"username": "webuser", "action": "start", "script": "app.py", "port": "80"}, "invalid python port"},
	}
	for _, tt := range tests {
		_, err := dispatch(Request{Action: "site.python-app", Params: tt.params})
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestDispatchRejectsBadRubyAppInput(t *testing.T) {
	tests := []struct {
		name   string
		params map[string]string
		want   string
	}{
		{"username", map[string]string{"username": "bad;user", "action": "start", "script": "config.ru", "port": "9292"}, "invalid username"},
		{"action", map[string]string{"username": "webuser", "action": "restart", "script": "config.ru", "port": "9292"}, "invalid ruby action"},
		{"script", map[string]string{"username": "webuser", "action": "start", "script": "config'; id; #", "port": "9292"}, "invalid ruby script"},
		{"port", map[string]string{"username": "webuser", "action": "start", "script": "config.ru", "port": "80"}, "invalid ruby port"},
	}
	for _, tt := range tests {
		_, err := dispatch(Request{Action: "site.ruby-app", Params: tt.params})
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestDispatchRejectsBadDotNetAppInput(t *testing.T) {
	tests := []struct {
		name   string
		params map[string]string
		want   string
	}{
		{"username", map[string]string{"username": "bad;user", "action": "start", "script": "app.dll", "port": "5080"}, "invalid username"},
		{"action", map[string]string{"username": "webuser", "action": "restart", "script": "app.dll", "port": "5080"}, "invalid dotnet action"},
		{"script", map[string]string{"username": "webuser", "action": "start", "script": "app.dll'; id; #", "port": "5080"}, "invalid dotnet script"},
		{"port", map[string]string{"username": "webuser", "action": "start", "script": "app.dll", "port": "80"}, "invalid dotnet port"},
	}
	for _, tt := range tests {
		_, err := dispatch(Request{Action: "site.dotnet-app", Params: tt.params})
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestDispatchRejectsBadQueueWorkerInput(t *testing.T) {
	tests := []struct {
		name   string
		params map[string]string
		want   string
	}{
		{"username", map[string]string{"username": "bad;user", "action": "start", "queue": "default", "processes": "1"}, "invalid username"},
		{"action", map[string]string{"username": "webuser", "action": "restart", "queue": "default", "processes": "1"}, "invalid queue worker action"},
		{"queue", map[string]string{"username": "webuser", "action": "start", "queue": "default; id", "processes": "1"}, "invalid queue name"},
		{"processes", map[string]string{"username": "webuser", "action": "start", "queue": "default", "processes": "0"}, "invalid process count"},
	}
	for _, tt := range tests {
		_, err := dispatch(Request{Action: "site.queue-worker", Params: tt.params})
		if err == nil || !strings.Contains(err.Error(), tt.want) {
			t.Errorf("%s error = %v, want %s", tt.name, err, tt.want)
		}
	}
}

func TestDispatchRejectsBadHstsMaxAge(t *testing.T) {
	for _, raw := range []string{"not-a-number", "-1"} {
		params := map[string]string{
			"username": "webuser",
			"enabled":  "true",
			"max_age":  raw,
		}
		_, err := dispatch(Request{Action: "site.hsts", Params: params})
		if err == nil || !strings.Contains(err.Error(), "invalid HSTS max age") {
			t.Errorf("dispatch(site.hsts) with max_age %q error = %v, want invalid HSTS max age", raw, err)
		}
	}
}

func TestDispatchRejectsBadPreviewPort(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"php":      "8.4",
		"port":     "80",
	}
	_, err := dispatch(Request{Action: "site.preview", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid preview port") {
		t.Fatalf("dispatch(site.preview) error = %v, want invalid preview port", err)
	}
}

func TestDispatchRejectsBadCanonicalHost(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"host":     "bad;domain",
	}
	_, err := dispatch(Request{Action: "site.canonical-host", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid domain") {
		t.Fatalf("dispatch(site.canonical-host) error = %v, want invalid domain", err)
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
		"pages":    `{"999":"not allowed"}`,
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

func TestDispatchRejectsBadParkingDomain(t *testing.T) {
	params := map[string]string{"domain": "bad;domain"}
	for _, action := range []string{"domain.park", "domain.unpark"} {
		_, err := dispatch(Request{Action: action, Params: params})
		if err == nil || !strings.Contains(err.Error(), "invalid domain") {
			t.Errorf("dispatch(%s) error = %v, want invalid domain", action, err)
		}
	}
}

func TestDispatchRejectsUnsafeProcessKill(t *testing.T) {
	for _, tc := range []struct{ pid, signal, want string }{
		{"1234; rm -rf /", "TERM", "invalid process id"},
		{"-1", "KILL", "invalid process id"},
		{"1234", "STOP", "invalid signal"},
	} {
		_, err := dispatch(Request{Action: "server.process-kill", Params: map[string]string{
			"pid": tc.pid, "signal": tc.signal,
		}})
		if err == nil || !strings.Contains(err.Error(), tc.want) {
			t.Errorf("dispatch(server.process-kill) pid=%q signal=%q error = %v, want %s", tc.pid, tc.signal, err, tc.want)
		}
	}
}

func TestDispatchRejectsUnsafePHPLimits(t *testing.T) {
	params := map[string]string{
		"username":                "webuser",
		"php":                     "8.4",
		"php_upload_max_filesize": "64M; deny all;",
	}
	_, err := dispatch(Request{Action: "site.php-settings", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid PHP upload_max_filesize") {
		t.Errorf("dispatch(site.php-settings) error = %v, want invalid PHP upload_max_filesize", err)
	}
}

func TestDispatchRejectsBadOpcacheVersion(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"php":      "8.4; rm -rf /",
		"enabled":  "true",
	}
	_, err := dispatch(Request{Action: "site.opcache", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid PHP version") {
		t.Errorf("dispatch(site.opcache) error = %v, want invalid PHP version", err)
	}
}

func TestDispatchRejectsBadFpmReloadVersion(t *testing.T) {
	params := map[string]string{
		"username": "webuser",
		"php":      "8.4; rm -rf /",
	}
	_, err := dispatch(Request{Action: "site.php-reload", Params: params})
	if err == nil || !strings.Contains(err.Error(), "invalid PHP version") {
		t.Errorf("dispatch(site.php-reload) error = %v, want invalid PHP version", err)
	}
}

func TestDispatchRejectsUnsafeProxyTarget(t *testing.T) {
	for _, target := range []string{
		"http://example.com:3000",
		"http://127.0.0.1:3000; rm -rf /",
		"http://127.0.0.1:70000",
	} {
		_, err := dispatch(Request{Action: "site.reverse-proxy", Params: map[string]string{
			"username": "webuser", "target": target,
		}})
		if err == nil || !strings.Contains(err.Error(), "invalid proxy target") {
			t.Errorf("dispatch(site.reverse-proxy) target=%q error = %v, want invalid proxy target", target, err)
		}
	}
}

func TestSiteFromParamsMapsUploadLimit(t *testing.T) {
	s := siteFromParams(map[string]string{
		"username":                "webuser",
		"php":                     "8.4",
		"php_upload_max_filesize": "64M",
	})
	if s.PHPUploadMaxSize != "64M" {
		t.Errorf("PHPUploadMaxSize = %q, want 64M", s.PHPUploadMaxSize)
	}
}

func TestDispatchRejectsBadQuarantineID(t *testing.T) {
	for _, action := range []string{"email.quarantine-view", "email.quarantine-release", "email.quarantine-delete"} {
		_, err := dispatch(Request{Action: action, Params: map[string]string{"id": "../SPAM001.eml"}})
		if err == nil || !strings.Contains(err.Error(), "invalid quarantine ID") {
			t.Errorf("dispatch(%s) error = %v, want invalid quarantine ID", action, err)
		}
	}
}

func TestDispatchRejectsBadQuarantineDomain(t *testing.T) {
	_, err := dispatch(Request{Action: "email.quarantine-list", Params: map[string]string{"domain": "bad;id"}})
	if err == nil || !strings.Contains(err.Error(), "invalid domain") {
		t.Errorf("dispatch quarantine list error = %v, want invalid domain", err)
	}
}

func TestDispatchRejectsBadTraceQueueID(t *testing.T) {
	_, err := dispatch(Request{Action: "email.queue-trace", Params: map[string]string{"queue_id": "bad;id"}})
	if err == nil || !strings.Contains(err.Error(), "invalid queue ID") {
		t.Errorf("dispatch queue trace error = %v, want invalid queue ID", err)
	}
}

func TestDispatchRejectsBadReputationIP(t *testing.T) {
	_, err := dispatch(Request{Action: "email.ip-reputation", Params: map[string]string{"ip": "bad;host"}})
	if err == nil || !strings.Contains(err.Error(), "invalid IPv4 address") {
		t.Errorf("dispatch ip reputation error = %v, want invalid IPv4 address", err)
	}
}

func TestDispatchRejectsBadDomainReplace(t *testing.T) {
	for _, domain := range []string{"https://old.example.com", "old.example.com; id", "localhost"} {
		_, err := dispatch(Request{Action: "site.wp-domain-replace", Params: map[string]string{
			"username": "webuser",
			"path":     "/home/webuser/site",
			"from":     domain,
			"to":       "new.example.com",
			"apply":    "1",
		}})
		if err == nil {
			t.Errorf("dispatch(site.wp-domain-replace from %q) = nil, want rejection", domain)
		}
	}
}

func TestDispatchRejectsBadWPCLICommand(t *testing.T) {
	for _, command := range []string{"plugin list; id", "shell", "db reset --yes", "plugin list --name='bad'"} {
		_, err := dispatch(Request{Action: "site.wp-cli", Params: map[string]string{
			"username": "webuser",
			"path":     "/home/webuser/site",
			"command":  command,
		}})
		if err == nil || !strings.Contains(err.Error(), "WP-CLI") {
			t.Errorf("dispatch(site.wp-cli %q) error = %v, want WP-CLI rejection", command, err)
		}
	}
}

func TestDispatchPhpInstallAndRemove(t *testing.T) {
	dir := t.TempDir()
	fakeApt := "#!/bin/sh\nexit 0\n"
	if err := os.WriteFile(filepath.Join(dir, "apt-get"), []byte(fakeApt), 0o755); err != nil {
		t.Fatalf("write fake apt-get: %v", err)
	}
	fakeSystemctl := "#!/bin/sh\nexit 0\n"
	if err := os.WriteFile(filepath.Join(dir, "systemctl"), []byte(fakeSystemctl), 0o755); err != nil {
		t.Fatalf("write fake systemctl: %v", err)
	}
	t.Setenv("PATH", dir)

	out, err := dispatch(Request{Action: "server.php-install", Params: map[string]string{"version": "8.4"}})
	if err != nil {
		t.Fatalf("dispatch(server.php-install) error = %v", err)
	}
	if !strings.Contains(out, "php version installed") {
		t.Errorf("dispatch install output = %q, want php version installed", out)
	}

	out, err = dispatch(Request{Action: "server.php-remove", Params: map[string]string{"version": "8.4"}})
	if err != nil {
		t.Fatalf("dispatch(server.php-remove) error = %v", err)
	}
	if !strings.Contains(out, "php version removed") {
		t.Errorf("dispatch remove output = %q, want php version removed", out)
	}
}
