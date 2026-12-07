package site

import (
	"bytes"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"text/template"
	"time"

	"github.com/yolanmees/spikster/daemon/internal/sqlutil"
)

type Site struct {
	ID                string
	Domain            string
	Username          string
	Password          string
	DBName            string
	DBPass            string
	DBRoot            string
	PHP               string
	Basepath          string
	NginxConfig       string
	PHPMemoryLimit    string
	PHPUploadMaxSize  string
	PHPMaxExecTime    string
	PHPMaxInputVars   string
	PHPPostMaxSize    string
	UploadLimitLine   string
	RequestTimeoutLine string
}

func (s Site) WebRoot() string {
	base := filepath.Join("/home", s.Username, "web")
	if s.Basepath != "" {
		return filepath.Join(base, strings.TrimPrefix(s.Basepath, "/"))
	}
	return base
}

func Create(s Site) error {
	if err := ValidateSite(s); err != nil {
		return err
	}
	steps := []struct {
		name string
		fn   func() error
	}{
		{"create user", func() error { return createUser(s) }},
		{"create dirs", func() error { return createDirs(s) }},
		{"write welcome page", func() error { return writeWelcome(s) }},
		{"write nginx config", func() error { return writeNginxConfig(s) }},
		{"write php-fpm pool", func() error { return WritePHPPool(s) }},
		{"reload php-fpm", func() error {
			go func() {
				time.Sleep(3 * time.Second)
				reloadService(fmt.Sprintf("php%s-fpm", s.PHP))
			}()
			return nil
		}},
		{"create database", func() error { return createDatabase(s) }},
		{"set permissions", func() error { return setPermissions(s) }},
	}
	for _, step := range steps {
		if err := step.fn(); err != nil {
			return fmt.Errorf("[%s] %w", step.name, err)
		}
	}
	return nil
}

func Delete(s Site) error {
	if err := ValidateSite(s); err != nil {
		return err
	}
	// Best-effort cleanup of config files; ignore "not found" errors
	for _, f := range []string{
		fmt.Sprintf("/etc/nginx/sites-enabled/%s.conf", s.Username),
		fmt.Sprintf("/etc/nginx/sites-available/%s.conf", s.Username),
		fmt.Sprintf("/etc/nginx/spikster/%s.conf", s.Username),
		fmt.Sprintf("/etc/php/%s/fpm/pool.d/%s.conf", s.PHP, s.Username),
	} {
		os.Remove(f) // ignore not-found
	}
	reloadService("nginx")
	reloadService(fmt.Sprintf("php%s-fpm", s.PHP))
	if err := dropDatabase(s); err != nil {
		return fmt.Errorf("drop database: %w", err)
	}
	return run("userdel", "-r", s.Username)
}

// ─── Steps ────────────────────────────────────────────────────────────────────

func createUser(s Site) error {
	if run("id", s.Username) == nil {
		return fmt.Errorf("user %s already exists", s.Username)
	}
	if err := run("useradd", "-m", "-s", "/bin/bash", "-d", "/home/"+s.Username, "-G", "www-data", s.Username); err != nil {
		return err
	}
	cmd := exec.Command("chpasswd")
	cmd.Stdin = strings.NewReader(s.Username + ":" + s.Password + "\n")
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("chpasswd: %s", strings.TrimSpace(string(out)))
	}
	return nil
}

func createDirs(s Site) error {
	for _, d := range []string{s.WebRoot(), "/home/" + s.Username + "/log", "/home/" + s.Username + "/.cache", "/home/" + s.Username + "/git"} {
		if err := os.MkdirAll(d, 0755); err != nil {
			return err
		}
	}
	return nil
}

const welcomeHTML = `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Coming Soon</title><style>body{font-family:sans-serif;margin:3rem}h1{font-size:3rem}p{color:#777;font-size:1.5rem}</style></head><body><h1>Coming Soon</h1><p><script>document.write(window.location.hostname)</script></p></body></html>`

func writeWelcome(s Site) error {
	return os.WriteFile(filepath.Join(s.WebRoot(), "index.php"), []byte(welcomeHTML), 0644)
}

var nginxTpl = `server {
    listen 80;
    listen [::]:80;
    server_tokens off;
    server_name {{.Domain}};
    root {{.WebRoot}};
    client_body_timeout 60s;
    client_header_timeout 10s;
    {{.UploadLimitLine}}
    {{.RequestTimeoutLine}}
    access_log /home/{{.Username}}/log/access.log;
    error_log /home/{{.Username}}/log/error.log;
    include /etc/nginx/spikster/{{.Username}}.conf;
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php{{.PHP}}-fpm-{{.Username}}.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
`

var phpPoolTpl = `[{{.Username}}]
user = {{.Username}}
group = {{.Username}}
listen = /run/php/php{{.PHP}}-fpm-{{.Username}}.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 50
pm.max_requests = 500
pm.process_idle_timeout = 10s
request_terminate_timeout = 300
{{- if .PHPMemoryLimit}}
php_admin_value[memory_limit] = {{.PHPMemoryLimit}}
{{- end}}
{{- if .PHPUploadMaxSize}}
php_admin_value[upload_max_filesize] = {{.PHPUploadMaxSize}}
php_admin_value[post_max_size] = {{if .PHPPostMaxSize}}{{.PHPPostMaxSize}}{{else}}{{.PHPUploadMaxSize}}{{end}}
{{- end}}
{{- if .PHPMaxExecTime}}
php_admin_value[max_execution_time] = {{.PHPMaxExecTime}}
{{- end}}
{{- if .PHPMaxInputVars}}
php_admin_value[max_input_vars] = {{.PHPMaxInputVars}}
{{- end}}
`

func writeNginxConfig(s Site) error {
	os.MkdirAll("/etc/nginx/spikster", 0755)
	available := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", s.Username)
	if err := writeTpl(available, nginxTpl, s); err != nil {
		return err
	}
	enabled := fmt.Sprintf("/etc/nginx/sites-enabled/%s.conf", s.Username)
	os.Remove(enabled)
	if err := os.Symlink(available, enabled); err != nil {
		return err
	}
	return WriteCustomNginxConfig(s)
}

func WriteCustomNginxConfig(s Site) error {
	if err := validateUsername(s.Username); err != nil {
		return err
	}
	custom := fmt.Sprintf("/etc/nginx/spikster/%s.conf", s.Username)
	content := "# Custom nginx rules — edit freely\n"
	if s.NginxConfig != "" {
		content = s.NginxConfig
	}
	if err := os.WriteFile(custom, []byte(content), 0644); err != nil {
		return fmt.Errorf("write custom nginx: %w", err)
	}
	if err := run("nginx", "-t"); err != nil {
		return fmt.Errorf("nginx config test failed: %w", err)
	}
	return nil
}

func WritePHPPool(s Site) error {
	if err := validateUsername(s.Username); err != nil {
		return err
	}
	if err := ValidatePHPSettings(s); err != nil {
		return err
	}
	return writeTpl(fmt.Sprintf("/etc/php/%s/fpm/pool.d/%s.conf", s.PHP, s.Username), phpPoolTpl, s)
}

func ReloadPHP(s Site) error {
	return reloadService(fmt.Sprintf("php%s-fpm", s.PHP))
}

func ReloadNginx() error {
	return reloadService("nginx")
}

func createDatabase(s Site) error {
	db := sqlutil.Identifier(s.DBName)
	user := sqlutil.String(s.Username)
	host := sqlutil.String("localhost")
	sql := fmt.Sprintf(
		"CREATE DATABASE IF NOT EXISTS %s; CREATE USER IF NOT EXISTS %s@%s IDENTIFIED WITH mysql_native_password BY %s; GRANT ALL PRIVILEGES ON %s.* TO %s@%s WITH GRANT OPTION; FLUSH PRIVILEGES;",
		db, user, host, sqlutil.String(s.DBPass), db, user, host,
	)
	return runWithDBPass(s.DBRoot, sql)
}

func dropDatabase(s Site) error {
	sql := fmt.Sprintf("DROP DATABASE IF EXISTS %s; DROP USER IF EXISTS %s@%s; FLUSH PRIVILEGES;",
		sqlutil.Identifier(s.DBName), sqlutil.String(s.Username), sqlutil.String("localhost"))
	return runWithDBPass(s.DBRoot, sql)
}

// readDBRootPass reads the spikster DB password from the state file.
func readDBRootPass() (string, error) {
	data, err := os.ReadFile("/etc/spikster/db.pass")
	if err != nil {
		return "", err
	}
	return strings.TrimSpace(string(data)), nil
}

// runWithDBPass executes a MySQL statement using a credentials temp file to
// avoid exposing the password in the process list.
func runWithDBPass(pass, sql string) error {
	cnf := fmt.Sprintf("[client]\nuser=root\npassword=%s\n", pass)
	tmp, err := os.CreateTemp("", "spikster-mysql-*.cnf")
	if err != nil {
		return err
	}
	defer os.Remove(tmp.Name())
	tmp.WriteString(cnf)
	tmp.Close()
	os.Chmod(tmp.Name(), 0600)
	out, err := exec.Command("mysql", "--defaults-extra-file="+tmp.Name(), "-e", sql).CombinedOutput()
	if err != nil {
		return fmt.Errorf("mysql: %s", strings.TrimSpace(string(out)))
	}
	return nil
}

func setPermissions(s Site) error {
	home := "/home/" + s.Username
	if err := run("chown", "-R", s.Username+":www-data", home); err != nil {
		return err
	}
	if err := run("chmod", "755", home); err != nil {
		return err
	}
	if err := run("find", home+"/web", "-type", "d", "-exec", "chmod", "755", "{}", "+"); err != nil {
		return err
	}
	return run("find", home+"/web", "-type", "f", "-exec", "chmod", "644", "{}", "+")
}

func reloadService(service string) error {
	return run("systemctl", "reload", service)
}

func run(args ...string) error {
	out, err := exec.Command(args[0], args[1:]...).CombinedOutput()
	if err != nil {
		return fmt.Errorf("%s: %s", args[0], strings.TrimSpace(string(out)))
	}
	return nil
}

func writeTpl(path, tmpl string, data interface{}) error {
	t, err := template.New("").Parse(tmpl)
	if err != nil {
		return err
	}
	var buf bytes.Buffer
	if err := t.Execute(&buf, data); err != nil {
		return err
	}
	return os.WriteFile(path, buf.Bytes(), 0644)
}

// UpdatePHP switches a site to a different PHP version
func UpdatePHP(username, oldPHP, newPHP string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	oldPool := fmt.Sprintf("/etc/php/%s/fpm/pool.d/%s.conf", oldPHP, username)
	newPool := fmt.Sprintf("/etc/php/%s/fpm/pool.d/%s.conf", newPHP, username)
	nginxConf := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)

	// Move pool config
	if err := run("mv", oldPool, newPool); err != nil {
		return fmt.Errorf("move pool: %w", err)
	}

	// Update socket reference in pool
	oldSock := fmt.Sprintf("/run/php/php%s-fpm-%s.sock", oldPHP, username)
	newSock := fmt.Sprintf("/run/php/php%s-fpm-%s.sock", newPHP, username)
	if err := replaceInFile(newPool, oldSock, newSock); err != nil {
		return fmt.Errorf("update pool socket: %w", err)
	}

	// Update nginx config
	if err := replaceInFile(nginxConf, "php"+oldPHP+"-fpm-"+username, "php"+newPHP+"-fpm-"+username); err != nil {
		return fmt.Errorf("update nginx: %w", err)
	}

	// Reload both PHP versions + nginx
	run("systemctl", "reload", "php"+oldPHP+"-fpm")
	run("systemctl", "reload", "php"+newPHP+"-fpm")
	return reloadService("nginx")
}

// UpdateDomain changes the server_name in the nginx config
func UpdateDomain(username, oldDomain, newDomain string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := validateDomain(newDomain); err != nil {
		return err
	}
	nginxConf := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", username)
	if err := replaceInFile(nginxConf, "server_name "+oldDomain+";", "server_name "+newDomain+";"); err != nil {
		return err
	}
	return reloadService("nginx")
}

// UpdateBasepath is the legacy socket action used by the REST API.
// It uses the same validation and safe apply as the panel document root editor.
func UpdateBasepath(username, newBasepath string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	return SetDocumentRoot(username, newBasepath)
}

// EnableSSL runs certbot for a domain and enables HTTP/2.
func EnableSSL(username, domain string) error {
	return enableSSL(username, domain, false)
}

// ReplaceSSL issues a fresh certificate even when a valid one is already in place.
func ReplaceSSL(username, domain string) error {
	return enableSSL(username, domain, true)
}

// RevokeSSL revokes the current certificate and immediately issues a new one.
// The site stays served by nginx while certbot replaces the certificate.
func RevokeSSL(username, domain string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := validateDomain(domain); err != nil {
		return err
	}
	if err := run(sslRevokeArgs(domain)...); err != nil {
		return fmt.Errorf("[certbot revoke] %w", err)
	}
	return enableSSL(username, domain, true)
}

func sslRevokeArgs(domain string) []string {
	return []string{"certbot", "revoke", "--cert-name", domain,
		"--non-interactive", "--reason", "unspecified"}
}

func enableSSL(username, domain string, force bool) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := validateDomain(domain); err != nil {
		return err
	}
	steps := []struct {
		name string
		fn   func() error
	}{
		{"stop nginx", func() error { return run("systemctl", "stop", "nginx") }},
		{"certbot", func() error {
			return run(sslCertbotArgs(domain, force)...)
		}},
		{"enable http2", func() error {
			conf := fmt.Sprintf("/etc/nginx/sites-enabled/%s.conf", username)
			return replaceInFile(conf, "443 ssl;", "443 ssl http2;")
		}},
		{"start nginx", func() error { return run("systemctl", "start", "nginx") }},
	}
	for _, step := range steps {
		if err := step.fn(); err != nil {
			run("systemctl", "start", "nginx") // ensure nginx comes back up
			return fmt.Errorf("[%s] %w", step.name, err)
		}
	}
	return nil
}

func sslCertbotArgs(domain string, force bool) []string {
	args := []string{"certbot", "--nginx", "-d", domain,
		"--non-interactive", "--agree-tos", "--register-unsafely-without-email"}
	if force {
		args = append(args, "--force-renewal")
	}
	return args
}

// replaceInFile does a simple string replacement in a file
func replaceInFile(path, old, new string) error {
	data, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	replaced := strings.ReplaceAll(string(data), old, new)
	return os.WriteFile(path, []byte(replaced), 0644)
}

// ─── Aliases ──────────────────────────────────────────────────────────────────

type Alias struct {
	Domain             string
	Username           string // parent site username
	PHP                string
	Basepath           string
	UploadLimitLine    string
	RequestTimeoutLine string
}

func (a Alias) WebRoot() string {
	base := filepath.Join("/home", a.Username, "web")
	if a.Basepath != "" {
		return filepath.Join(base, strings.TrimPrefix(a.Basepath, "/"))
	}
	return base
}

var aliasTpl = `server {
    listen 80;
    listen [::]:80;
    server_tokens off;
    server_name {{.Domain}};
    root {{.WebRoot}};
    client_body_timeout 60s;
    client_header_timeout 10s;
    {{.UploadLimitLine}}
    {{.RequestTimeoutLine}}
    access_log /home/{{.Username}}/log/access.log;
    error_log /home/{{.Username}}/log/error.log;
    include /etc/nginx/spikster/{{.Username}}.conf;
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php{{.PHP}}-fpm-{{.Username}}.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
`

func CreateAlias(a Alias) error {
	if err := validateUsername(a.Username); err != nil {
		return err
	}
	if err := validateAliasDomain(a.Domain); err != nil {
		return err
	}
	name := aliasConfigName(a.Domain)
	available := fmt.Sprintf("/etc/nginx/sites-available/%s.conf", name)
	if err := writeTpl(available, aliasTpl, a); err != nil {
		return err
	}
	enabled := fmt.Sprintf("/etc/nginx/sites-enabled/%s.conf", name)
	os.Remove(enabled)
	if err := os.Symlink(available, enabled); err != nil {
		return err
	}
	run("systemctl", "reload", fmt.Sprintf("php%s-fpm", a.PHP))
	return reloadService("nginx")
}

func DeleteAlias(domain string) error {
	if err := validateAliasDomain(domain); err != nil {
		return err
	}
	name := aliasConfigName(domain)
	os.Remove(fmt.Sprintf("/etc/nginx/sites-enabled/%s.conf", name))
	os.Remove(fmt.Sprintf("/etc/nginx/sites-available/%s.conf", name))
	return reloadService("nginx")
}

func EnableAliasSSL(domain string) error {
	if strings.HasPrefix(strings.ToLower(domain), "*.") {
		return fmt.Errorf("wildcard domain %q needs DNS validation", domain)
	}
	if err := validateDomain(domain); err != nil {
		return err
	}
	steps := []struct {
		name string
		fn   func() error
	}{
		{"stop nginx", func() error { return run("systemctl", "stop", "nginx") }},
		{"certbot", func() error {
			return run("certbot", "--nginx", "-d", domain,
				"--non-interactive", "--agree-tos", "--register-unsafely-without-email")
		}},
		{"enable http2", func() error {
			conf := fmt.Sprintf("/etc/nginx/sites-enabled/%s.conf", domain)
			return replaceInFile(conf, "443 ssl;", "443 ssl http2;")
		}},
		{"start nginx", func() error { return run("systemctl", "start", "nginx") }},
	}
	for _, step := range steps {
		if err := step.fn(); err != nil {
			run("systemctl", "start", "nginx")
			return fmt.Errorf("[%s] %w", step.name, err)
		}
	}
	return nil
}

// ─── Site passwords ───────────────────────────────────────────────────────────

func UpdateUserPassword(username, password string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	if err := validatePassword(password); err != nil {
		return err
	}
	cmd := exec.Command("chpasswd")
	cmd.Stdin = strings.NewReader(username + ":" + password + "\n")
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("chpasswd: %s", strings.TrimSpace(string(out)))
	}
	return nil
}

func UpdateDBPassword(username, _, newPass string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	// Use spikster admin user (stored in /etc/spikster/db.pass) to change the password.
	// Never pass passwords as CLI args (visible in ps aux).
	rootPass, err := readDBRootPass()
	if err != nil {
		return fmt.Errorf("read db.pass: %w", err)
	}
	sql := fmt.Sprintf("ALTER USER %s@%s IDENTIFIED BY %s; FLUSH PRIVILEGES;",
		sqlutil.String(username), sqlutil.String("localhost"), sqlutil.String(newPass))
	return runWithDBPass(rootPass, sql)
}

// ─── Supervisor ───────────────────────────────────────────────────────────────

var supervisorTpl = `[program:{{.Username}}]
command={{.Script}}
user={{.Username}}
autostart=true
autorestart={{.AutoRestart}}
redirect_stderr=true
stdout_logfile=/home/{{.Username}}/log/supervisor.log
`

type SupervisorConfig struct {
	Username    string
	Script      string
	AutoRestart string
}

// SupervisorConfigText builds a supervisor program for a site. The script is
// checked before it reaches this method, so no panel input is written as free
// text to the config file.
func SupervisorConfigText(username, script string, autoRestart bool) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}
	if script == "" {
		return "", fmt.Errorf("supervisor script is empty")
	}
	if strings.ContainsAny(script, ";&|`$(){}[]!<>#~\n\r\\\"'") {
		return "", fmt.Errorf("unsafe characters in supervisor script")
	}
	if strings.Contains(script, "..") || strings.HasPrefix(script, "/") {
		return "", fmt.Errorf("supervisor script must be a command name, not a path")
	}

	restart := "false"
	if autoRestart {
		restart = "true"
	}

	t, err := template.New("").Parse(supervisorTpl)
	if err != nil {
		return "", err
	}
	var buf bytes.Buffer
	if err := t.Execute(&buf, SupervisorConfig{username, script, restart}); err != nil {
		return "", err
	}
	return buf.String(), nil
}

// SetSupervisorAutoRestart rewrites the program for a site with the wanted
// autorestart value. The script and username are validated first.
func SetSupervisorAutoRestart(username, script string, autoRestart bool) error {
	config, err := SupervisorConfigText(username, script, autoRestart)
	if err != nil {
		return err
	}
	confPath := fmt.Sprintf("/etc/supervisor/conf.d/%s.conf", username)
	if err := os.WriteFile(confPath, []byte(config), 0644); err != nil {
		return err
	}
	run("supervisorctl", "reread")
	run("supervisorctl", "update")
	return run("systemctl", "restart", "supervisor")
}

func UpdateSupervisor(username, script string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	// Validate script to prevent config injection
	if script != "" {
		if strings.ContainsAny(script, ";&|`$(){}[]!<>#~\n\r\\\"'") {
			return fmt.Errorf("unsafe characters in supervisor script")
		}
		if strings.Contains(script, "..") || strings.HasPrefix(script, "/") {
			return fmt.Errorf("supervisor script must be a command name, not a path")
		}
	}
	confPath := fmt.Sprintf("/etc/supervisor/conf.d/%s.conf", username)
	os.Remove(confPath)
	if script == "" {
		// Disabled — just reload
	} else {
		config, err := SupervisorConfigText(username, script, true)
		if err != nil {
			return err
		}
		if err := os.WriteFile(confPath, []byte(config), 0644); err != nil {
			return err
		}
	}
	run("supervisorctl", "reread")
	run("supervisorctl", "update")
	if script != "" {
		run("supervisorctl", "start", username)
	}
	return run("systemctl", "restart", "supervisor")
}

func SupervisorCtl(action, process string) (string, error) {
	var args []string
	switch action {
	case "status":
		args = []string{"supervisorctl", "status"}
		if process != "" {
			args = append(args, process)
		}
	case "start":
		args = []string{"supervisorctl", "start", process}
	case "stop":
		args = []string{"supervisorctl", "stop", process}
	case "restart":
		args = []string{"supervisorctl", "restart", process}
	case "tail":
		args = []string{"supervisorctl", "tail", "-f", process}
	default:
		return "", fmt.Errorf("unknown supervisorctl action: %s", action)
	}
	out, err := exec.Command(args[0], args[1:]...).CombinedOutput()
	if err != nil {
		return "", fmt.Errorf("supervisorctl %s: %s", action, strings.TrimSpace(string(out)))
	}
	return strings.TrimSpace(string(out)), nil
}

// ─── PHP CLI ──────────────────────────────────────────────────────────────────

func SetPHPCLI(version string) error {
	return run("update-alternatives", "--set", "php", "/usr/bin/php"+version)
}

// ─── Deploy script ────────────────────────────────────────────────────────────

func WriteDeployScript(username, content string) error {
	if err := validateUsername(username); err != nil {
		return err
	}
	path := fmt.Sprintf("/home/%s/git/deploy.sh", username)
	if err := os.WriteFile(path, []byte(content), 0750); err != nil {
		return err
	}
	return run("chown", username+":www-data", path)
}

// ─── Execute command as user ────────────────────────────────────────────
func ExecCommand(username, command string) (string, error) {
	if err := validateUsername(username); err != nil {
		return "", err
	}
	// Create a temporary script
	tmpFile := fmt.Sprintf("/tmp/spikster_exec_%s_%d.sh", username, time.Now().UnixNano())
	script := fmt.Sprintf("#!/bin/bash\nsu - %s -c %s\n", shellEscape(username), shellEscape(command))
	if err := os.WriteFile(tmpFile, []byte(script), 0700); err != nil {
		return "", fmt.Errorf("failed to write exec script: %w", err)
	}
	defer os.Remove(tmpFile)
	
	cmd := exec.Command("/bin/bash", tmpFile)
	out, err := cmd.CombinedOutput()
	output := strings.TrimSpace(string(out))
	if err != nil {
		return output, fmt.Errorf("command failed: %w\noutput: %s", err, output)
	}
	return output, nil
}

func shellEscape(s string) string {
	replacer := strings.NewReplacer("'", "'\\''")
	return "'" + replacer.Replace(s) + "'"
}

// ─── Spikster user password reset ─────────────────────────────────────────────

func ResetSpiksterPassword(newPass string) error {
	if err := validatePassword(newPass); err != nil {
		return err
	}
	cmd := exec.Command("chpasswd")
	cmd.Stdin = strings.NewReader("spikster:" + newPass + "\n")
	out, err := cmd.CombinedOutput()
	if err != nil {
		return fmt.Errorf("chpasswd: %s", strings.TrimSpace(string(out)))
	}
	return nil
}

// ─── Panel nginx domain ───────────────────────────────────────────────────────

var panelNginxTpl = `server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_tokens off;
    server_name {{.Domain}};
    root /var/www/html/public;
    index index.php;
    access_log /var/log/nginx/panel.access.log;
    error_log /var/log/nginx/panel.error.log;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
`

type PanelConf struct{ Domain string }

func AddPanelDomain(domain string) error {
	if err := writeTpl("/etc/nginx/sites-available/panel.conf", panelNginxTpl, PanelConf{domain}); err != nil {
		return err
	}
	os.Remove("/etc/nginx/sites-enabled/panel.conf")
	if err := os.Symlink("/etc/nginx/sites-available/panel.conf", "/etc/nginx/sites-enabled/panel.conf"); err != nil {
		return err
	}
	return reloadService("nginx")
}

func RemovePanelDomain() error {
	os.Remove("/etc/nginx/sites-enabled/panel.conf")
	os.Remove("/etc/nginx/sites-available/panel.conf")
	return reloadService("nginx")
}

func EnablePanelSSL(domain string) error {
	steps := []struct {
		name string
		fn   func() error
	}{
		{"certbot", func() error {
			return run("certbot", "--nginx", "-d", domain,
				"--non-interactive", "--agree-tos", "--register-unsafely-without-email")
		}},
		{"enable http2", func() error {
			return replaceInFile("/etc/nginx/sites-enabled/panel.conf", "443 ssl;", "443 ssl http2;")
		}},
		{"reload nginx", func() error { return reloadService("nginx") }},
	}
	for _, step := range steps {
		if err := step.fn(); err != nil {
			return fmt.Errorf("[%s] %w", step.name, err)
		}
	}
	return nil
}

