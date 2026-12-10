package socket

import (
	"encoding/json"
	"fmt"
	"net"
	"strconv"
	"time"
	"log"
	"os"
	"os/exec"
	"bufio"
	"strings"
	"path/filepath"

	"github.com/yolanmees/spikster/daemon/internal/backup"
	"github.com/yolanmees/spikster/daemon/internal/email"
	"github.com/yolanmees/spikster/daemon/internal/metrics"
	"github.com/yolanmees/spikster/daemon/internal/server"
	"github.com/yolanmees/spikster/daemon/internal/cron"
	"github.com/yolanmees/spikster/daemon/internal/ftp"
	"github.com/yolanmees/spikster/daemon/internal/site"
	"github.com/yolanmees/spikster/daemon/internal/installer"
	"github.com/yolanmees/spikster/daemon/internal/modulehost"
	"github.com/yolanmees/spikster/daemon/internal/socketpath"
	"github.com/yolanmees/spikster/daemon/internal/wordpress"
)

type Request struct {
	Action string            `json:"action"`
	Params map[string]string `json:"params"`
}

type Response struct {
	Success bool   `json:"success"`
	Output  string `json:"output"`
	Error   string `json:"error,omitempty"`
}

func Start() {
	modulehost.LoadModules("/var/www/html/Modules")
	path := socketpath.Path()
	os.Remove(path)
	l, err := net.Listen("unix", path)
	if err != nil {
		log.Printf("Failed to start socket: %v", err)
		return
	}
	defer l.Close()
	os.Chmod(path, 0660)
	fmt.Println("spikster daemon listening on", path)

	for {
		conn, err := l.Accept()
		if err != nil {
			log.Println("Accept error:", err)
			continue
		}
		go handle(conn)
	}
}

func handle(conn net.Conn) {
	defer conn.Close()

	// Require token authentication (same as TCP handler)
	token, err := readDaemonToken()
	if err != nil {
		log.Printf("Unix socket auth: cannot read daemon token: %v", err)
		respond(conn, false, "", "authentication error")
		return
	}

	reader := bufio.NewReader(conn)
	line, err := reader.ReadString('\n')
	if err != nil {
		respond(conn, false, "", "authentication required")
		return
	}

	line = strings.TrimSpace(line)
	parts := strings.SplitN(line, " ", 2)
	if len(parts) != 2 || parts[0] != "TOKEN" || parts[1] != token {
		respond(conn, false, "", "unauthorized")
		return
	}

	var req Request
	if err := json.NewDecoder(reader).Decode(&req); err != nil {
		respond(conn, false, "", "invalid request")
		return
	}
	output, err := dispatch(req)
	if err != nil {
		auditLog(req.Action, false, err.Error())
		respond(conn, false, output, err.Error())
		return
	}
	auditLog(req.Action, true, "")
	respond(conn, true, output, "")
}

// auditLog writes an action entry to /var/log/spikster-daemon.log.
func auditLog(action string, success bool, errMsg string) {
	f, err := os.OpenFile("/var/log/spikster-daemon.log",
		os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0640)
	if err != nil {
		log.Printf("audit log: %v", err)
		return
	}
	defer f.Close()
	status := "OK"
	if !success {
		status = "ERR: " + errMsg
	}
	fmt.Fprintf(f, "%s  action=%-40s  %s\n",
		time.Now().Format("2006-01-02 15:04:05"), action, status)
}

func respond(conn net.Conn, success bool, output, errMsg string) {
	json.NewEncoder(conn).Encode(Response{Success: success, Output: output, Error: errMsg})
}

func dispatch(req Request) (string, error) {
	switch req.Action {

	// ── Metrics ──────────────────────────────────────────────────────────────
	case "metrics":
		out, err := metrics.CollectJSON()
		if err != nil { return "", err }
		return out, nil

	// ── Malware scan ─────────────────────────────────────────────────────────
	case "server.malware-scan":
		out, err := server.MalwareScan()
		if err != nil { return "", err }
		return out, nil

	// ── Process management ────────────────────────────────────────────────
	case "server.process-list":
		out, err := server.ProcessListJSON(req.Params["sort"], req.Params["desc"] == "true")
		if err != nil { return "", err }
		return out, nil

	case "server.process-kill":
		if err := server.KillProcess(req.Params["pid"], req.Params["signal"]); err != nil { return "", err }
		return "process signaled", nil

	// ── Disk and mount information ───────────────────────────────────────────
	case "server.disk-list":
		out, err := server.DiskListJSON()
		if err != nil { return "", err }
		return out, nil

	case "server.mount-list":
		out, err := server.MountListJSON("/etc/fstab")
		if err != nil { return "", err }
		return out, nil

	case "server.mount-add":
		entry := server.MountEntry{
			Device:     req.Params["device"],
			MountPoint: req.Params["mount_point"],
			FsType:     req.Params["fs_type"],
			Options:    req.Params["options"],
		}
		if err := server.AddMount("/etc/fstab", entry); err != nil { return "", err }
		return "mount entry added", nil

	case "server.mount-edit":
		entry := server.MountEntry{
			Device:     req.Params["device"],
			MountPoint: req.Params["mount_point"],
			FsType:     req.Params["fs_type"],
			Options:    req.Params["options"],
		}
		if err := server.EditMount("/etc/fstab", entry); err != nil { return "", err }
		return "mount entry updated", nil

	case "server.partition-create":
		if err := server.CreatePartition(
			req.Params["device"],
			req.Params["start"],
			req.Params["size"],
			req.Params["confirm"] == "yes",
		); err != nil { return "", err }
		return "partition created", nil

	case "server.mount-apply":
		if err := server.ApplyMount("/etc/fstab", req.Params["mount_point"]); err != nil { return "", err }
		return "mount applied", nil

	case "server.mount-remove":
		if err := server.RemoveMount("/etc/fstab", req.Params["mount_point"]); err != nil { return "", err }
		return "mount entry removed", nil

	case "server.mount-backup-restore":
		if err := server.RestoreMountBackup("/etc/fstab"); err != nil { return "", err }
		return "fstab backup restored", nil

	// ── Security updates ─────────────────────────────────────────────────
	case "server.security-updates":
		out, err := server.SecurityUpdatesJSON()
		if err != nil { return "", err }
		return out, nil

	// ── Web server config check ──────────────────────────────────────────
	case "server.nginx.test":
		out, err := server.TestNginxConfig()
		if err != nil { return "", err }
		return out, nil

	// ── Panel domain restriction ─────────────────────────────────────────
	case "panel_domain_restrict":
		domain := req.Params["domain"]
		if err := server.ApplyPanelDomainRestrict(domain); err != nil {
			return "", err
		}
		out, _ := json.Marshal(map[string]bool{"ok": true})
		return string(out), nil

	// ── Service management ────────────────────────────────────────────────
	case "restart":
		return systemctlAction("restart", req.Params["service"])
	case "start":
		return systemctlAction("start", req.Params["service"])
	case "stop":
		return systemctlAction("stop", req.Params["service"])
	case "reload":
		return systemctlAction("reload", req.Params["service"])
	case "status":
		return systemctlAction("status", req.Params["service"])

	case "nginx.quic-support":
		out, _ := json.Marshal(map[string]bool{"supported": site.NginxSupportsQUIC()})
		return string(out), nil

	// ── Site management ───────────────────────────────────────────────────
	case "site.create":
		s := siteFromParams(req.Params)
		if err := site.Create(s); err != nil {
			return "", err
		}
		return "site created", nil

	case "site.delete":
		s := siteFromParams(req.Params)
		if err := site.Delete(s); err != nil {
			return "", err
		}
		return "site deleted", nil

	case "site.clone":
		clone := site.CloneRequest{
			SourceUsername: req.Params["source_username"],
			SourceDBName:   req.Params["source_db_name"],
			SourceBasepath: req.Params["source_basepath"],
			Target:         siteFromParams(req.Params),
		}
		if err := site.Clone(clone); err != nil { return "", err }
		return "site cloned", nil

	case "site.update-php":
		err := site.UpdatePHP(req.Params["username"], req.Params["old_php"], req.Params["new_php"])
		if err != nil { return "", err }
		return "php updated", nil

	case "site.update-domain":
		err := site.UpdateDomain(req.Params["username"], req.Params["old_domain"], req.Params["new_domain"])
		if err != nil { return "", err }
		return "domain updated", nil

	case "site.update-basepath":
		err := site.UpdateBasepath(req.Params["username"], req.Params["basepath"])
		if err != nil { return "", err }
		return "basepath updated", nil

	case "site.document-root":
		err := site.SetDocumentRoot(req.Params["username"], req.Params["root"])
		if err != nil { return "", err }
		return "document root updated", nil

	case "site.ssl":
		err := site.EnableSSL(req.Params["username"], req.Params["domain"])
		if err != nil { return "", err }
		return "ssl enabled", nil

	case "site.ssl-replace":
		err := site.ReplaceSSL(req.Params["username"], req.Params["domain"])
		if err != nil { return "", err }
		return "ssl replaced", nil

	case "site.ssl-revoke":
		err := site.RevokeSSL(req.Params["username"], req.Params["domain"])
		if err != nil { return "", err }
		return "ssl revoked and reissued", nil
	case "site.ssl-wildcard":
		err := site.EnableWildcardSSL(req.Params["username"], req.Params["domain"], req.Params["token"])
		if err != nil { return "", err }
		return "wildcard ssl enabled", nil
	case "site.ssl-wildcard-renew":
		err := site.RenewWildcardSSL(req.Params["domain"])
		if err != nil { return "", err }
		return "wildcard ssl renewed", nil
	case "site.ssl-custom":
		err := site.InstallCustomCertificate(
			req.Params["username"], req.Params["domain"],
			req.Params["certificate"], req.Params["chain"], req.Params["private_key"],
		)
		if err != nil { return "", err }
		return "custom certificate installed", nil

	// ── Alias management ─────────────────────────────────────────────────
	case "alias.create":
		a := site.Alias{
			Domain:             req.Params["domain"],
			Username:           req.Params["username"],
			PHP:                req.Params["php"],
			Basepath:           req.Params["basepath"],
			UploadLimitLine:    site.UploadLimitLine(req.Params["nginx_upload_limit"]),
			RequestTimeoutLine: site.RequestTimeoutLine(requestTimeoutFromParams(req.Params)),
		}
		if err := site.CreateAlias(a); err != nil { return "", err }
		return "alias created", nil

	case "alias.delete":
		if err := site.DeleteAlias(req.Params["domain"]); err != nil { return "", err }
		return "alias deleted", nil

	case "alias.ssl":
		if err := site.EnableAliasSSL(req.Params["domain"]); err != nil { return "", err }
		return "alias ssl enabled", nil

	// ── Parking page ─────────────────────────────────────────────────────
	case "domain.park":
		if err := site.CreateParking(req.Params["domain"]); err != nil { return "", err }
		return "parking page created", nil

	case "domain.unpark":
		if err := site.DeleteParking(req.Params["domain"]); err != nil { return "", err }
		return "parking page removed", nil

	// ── Cron management ──────────────────────────────────────────────────
	case "cron.write":
		if err := cron.Write(req.Params["content"]); err != nil { return "", err }
		return "cron updated", nil

	case "cron.read":
		content, err := cron.Read()
		if err != nil { return "", err }
		return content, nil

	// ── Site passwords ───────────────────────────────────────────────────────
	case "site.user-password":
		err := site.UpdateUserPassword(req.Params["username"], req.Params["password"])
		if err != nil { return "", err }
		return "password updated", nil

	case "site.db-password":
		err := site.UpdateDBPassword(req.Params["username"], req.Params["old_pass"], req.Params["new_pass"])
		if err != nil { return "", err }
		return "db password updated", nil

	// ── Supervisor ────────────────────────────────────────────────────────────
	case "site.supervisor":
		err := site.UpdateSupervisor(req.Params["username"], req.Params["script"])
		if err != nil { return "", err }
		return "supervisor updated", nil

	case "site.supervisor-auto-restart":
		autoRestart := req.Params["auto_restart"] == "true"
		err := site.SetSupervisorAutoRestart(req.Params["username"], req.Params["script"], autoRestart)
		if err != nil { return "", err }
		return "supervisor auto restart updated", nil

	case "server.supervisorctl":
		process := req.Params["process"]
		if process != "" && !safeProcessName(process) {
			return "", fmt.Errorf("invalid process name: %q", process)
		}
		out, err := site.SupervisorCtl(req.Params["action"], process)
		if err != nil { return "", err }
		return out, nil

	// ── PHP CLI ───────────────────────────────────────────────────────────────
	case "server.php-cli":
		err := site.SetPHPCLI(req.Params["version"])
		if err != nil { return "", err }
		return "php cli updated", nil

	case "server.php-install":
		php := installer.PHP{Version: req.Params["version"]}
		if err := php.Install(); err != nil { return "", err }
		return "php version installed", nil

	case "server.php-remove":
		php := installer.PHP{Version: req.Params["version"]}
		if err := php.Remove(); err != nil { return "", err }
		return "php version removed", nil

	// ── Deploy ──────────────────────────────────────────────────────────────────
	case "site.deploy":
		d := site.DeployParams{
			Username:      req.Params["username"],
			RepoURL:       req.Params["repo_url"],
			Branch:        req.Params["branch"],
			PHP:           req.Params["php"],
			DeployKey:     req.Params["deploy_key"] == "true",
			Composer:      req.Params["composer"] == "true",
			NPM:           req.Params["npm"] == "true",
			ArtisanMig:    req.Params["artisan_migrate"] == "true",
			ArtisanCache:  req.Params["artisan_cache"] == "true",
			BuildCommand:  req.Params["build_command"],
			PublishDir:    req.Params["publish_dir"],
		}
		out, err := site.Deploy(d)
		if err != nil { return "", err }
		return out, nil

	case "site.deploy-key-generate":
		out, err := site.GenerateDeployKey(req.Params["username"])
		if err != nil { return "", err }
		return out, nil

	case "site.deploy-key-remove":
		if err := site.RemoveDeployKey(req.Params["username"]); err != nil { return "", err }
		return "deploy key removed", nil

	case "site.deploy-rollback":
		out, err := site.DeployRollback(req.Params["username"], req.Params["commit_hash"])
		if err != nil { return "", err }
		return out, nil

	case "site.release-activate":
		p := site.ReleaseParams{
			Username:     req.Params["username"],
			RepoURL:      req.Params["repo_url"],
			Branch:       req.Params["branch"],
			PHP:          req.Params["php"],
			DeployKey:    req.Params["deploy_key"] == "true",
			BuildCommand: req.Params["build_command"],
			PublishDir:   req.Params["publish_dir"],
		}
		out, err := site.ActivateRelease(p)
		if err != nil { return "", err }
		return out, nil

	case "site.release-rollback":
		out, err := site.RollbackRelease(req.Params["username"], req.Params["release_dir"])
		if err != nil { return "", err }
		return out, nil

	case "site.release-root":
		if err := site.SetReleaseRoot(req.Params["username"], req.Params["publish_dir"]); err != nil {
			return "", err
		}
		return "release root updated", nil

	case "site.pr-preview-create":
		pr, err := site.ParsePrPreviewNumber(req.Params["pull_request"])
		if err != nil { return "", err }
		port, err := site.ParsePrPreviewNumber(req.Params["port"])
		if err != nil { return "", err }
		p := site.PrPreviewParams{
			Username:     req.Params["username"],
			PullRequest:  pr,
			RepoURL:      req.Params["repo_url"],
			Branch:       req.Params["branch"],
			PHP:          req.Params["php"],
			DeployKey:    req.Params["deploy_key"] == "true",
			BuildCommand: req.Params["build_command"],
			PublishDir:   req.Params["publish_dir"],
			Port:         8200 + port,
		}
		out, err := site.CreatePrPreview(p)
		if err != nil { return "", err }
		return out, nil

	case "site.pr-preview-remove":
		pr, err := site.ParsePrPreviewNumber(req.Params["pull_request"])
		if err != nil { return "", err }
		if err := site.RemovePrPreview(req.Params["username"], pr); err != nil {
			return "", err
		}
		return "preview removed", nil

	case "site.deploy-history":
		count := 10
		if n, err := strconv.Atoi(req.Params["count"]); err == nil && n > 0 {
			count = n
		}
		out, err := site.DeployHistory(req.Params["username"], count)
		if err != nil { return "", err }
		return out, nil

	// ── Deploy script ─────────────────────────────────────────────────────────
	case "site.php-settings":
		s := siteFromParams(req.Params)
		if err := site.WritePHPPool(s); err != nil {
			return "", err
		}
		if err := site.ReloadPHP(s); err != nil {
			return "", err
		}
		return "php settings updated", nil

	case "site.opcache":
		if err := site.SetOpcache(req.Params["username"], req.Params["php"], req.Params["enabled"] == "true"); err != nil {
			return "", err
		}
		return "opcache updated", nil

	case "site.php-reload":
		if err := site.ReloadSitePHP(req.Params["username"], req.Params["php"]); err != nil { return "", err }
		return "php fpm reloaded", nil

	case "site.exec":
		username := req.Params["username"]
		command := req.Params["command"]
		if command == "" {
			return "", fmt.Errorf("command is required")
		}
		out, err := site.ExecCommand(username, command)
		if err != nil {
			// Return output even on error (command may have failed but still produced output)
			return out, err
		}
		return out, nil

	case "site.exec-pty":
		out, err := site.RunPTYCommand(req.Params["username"], req.Params["path"], req.Params["command"])
		if err != nil {
			return out, err
		}
		return out, nil

	// ── Interactive site terminal ──────────────────────────────────────────
	case "site.pty-start":
		id, err := site.StartPTYSession(req.Params["username"], req.Params["path"])
		if err != nil { return "", err }
		out, _ := json.Marshal(site.PTYSessionResult{SessionID: id, Active: true})
		return string(out), nil

	case "site.pty-write":
		if err := site.WritePTYSession(req.Params["session_id"], req.Params["username"], req.Params["command"]); err != nil { return "", err }
		return "command sent", nil

	case "site.pty-read":
		output, active, err := site.ReadPTYSession(req.Params["session_id"], req.Params["username"])
		if err != nil { return "", err }
		out, _ := json.Marshal(site.PTYSessionResult{SessionID: req.Params["session_id"], Output: output, Active: active})
		return string(out), nil

	case "site.pty-stop":
		if err := site.StopPTYSession(req.Params["session_id"], req.Params["username"]); err != nil { return "", err }
		return "session stopped", nil

	case "site.deploy-script":
		err := site.WriteDeployScript(req.Params["username"], req.Params["content"])
		if err != nil { return "", err }
		return "deploy script updated", nil

	case "site.nginx-config":
		s := siteFromParams(req.Params)
		if err := site.WriteCustomNginxConfig(s); err != nil {
			return "", err
		}
		if err := site.ReloadNginx(); err != nil {
			return "", err
		}
		return "nginx config updated", nil

	case "site.https-redirect":
		if err := site.SetHttpsRedirect(req.Params["username"], req.Params["enabled"] == "true"); err != nil {
			return "", err
		}
		return "https redirect updated", nil

	case "site.hsts":
		maxAge := site.DefaultHstsMaxAge
		if raw := req.Params["max_age"]; raw != "" {
			parsed, err := strconv.Atoi(raw)
			if err != nil {
				return "", fmt.Errorf("invalid HSTS max age")
			}
			maxAge = parsed
		}
		if err := site.SetHsts(req.Params["username"], req.Params["enabled"] == "true", maxAge); err != nil {
			return "", err
		}
		return "hsts updated", nil

	case "site.min-tls":
		if err := site.SetMinTlsVersion(req.Params["username"], req.Params["version"]); err != nil {
			return "", err
		}
		return "minimum TLS version updated", nil

	case "site.directory-listing":
		if err := site.SetDirectoryListing(req.Params["username"], req.Params["enabled"] == "true"); err != nil {
			return "", err
		}
		return "directory listing updated", nil

	case "site.index-order":
		if err := site.SetIndexOrder(req.Params["username"], req.Params["order"]); err != nil {
			return "", err
		}
		return "index order updated", nil

	case "site.http-headers":
		headers, err := site.ParseHttpHeaders(req.Params["headers"])
		if err != nil { return "", err }
		if err := site.SetHttpHeaders(req.Params["username"], headers); err != nil {
			return "", err
		}
		return "http headers updated", nil

	case "site.nginx-directives":
		directives, err := site.ParseNginxDirectives(req.Params["directives"])
		if err != nil { return "", err }
		if err := site.SetNginxDirectives(req.Params["username"], directives); err != nil {
			return "", err
		}
		return "nginx directives updated", nil

	case "site.rewrite-rules":
		rules, err := site.ParseRewriteRules(req.Params["rules"])
		if err != nil { return "", err }
		if err := site.SetRewriteRules(req.Params["username"], rules); err != nil {
			return "", err
		}
		return "rewrite rules updated", nil

	case "site.mime-types":
		types, err := site.ParseMimeTypes(req.Params["types"])
		if err != nil { return "", err }
		if err := site.SetMimeTypes(req.Params["username"], types); err != nil {
			return "", err
		}
		return "mime types updated", nil

	case "site.nginx-upload-limit":
		if err := site.SetNginxUploadLimit(req.Params["username"], req.Params["limit"]); err != nil {
			return "", err
		}
		return "nginx upload limit updated", nil

	case "site.cors":
		rule, err := site.ParseCors(req.Params["origins"], req.Params["methods"])
		if err != nil { return "", err }
		if err := site.SetCors(req.Params["username"], rule); err != nil {
			return "", err
		}
		return "cors updated", nil

	case "site.request-timeout":
		timeout, err := strconv.Atoi(req.Params["timeout"])
		if err != nil {
			return "", err
		}
		if err := site.SetRequestTimeout(req.Params["username"], strconv.Itoa(timeout)); err != nil {
			return "", err
		}
		return "request timeout updated", nil

	case "site.proxy-headers":
		if err := site.SetProxyHeaders(req.Params["username"], req.Params["enabled"] == "true"); err != nil {
			return "", err
		}
		return "proxy headers updated", nil

	case "site.reverse-proxy":
		target, err := site.ParseProxyTarget(req.Params["target"])
		if err != nil { return "", err }
		if err := site.SetReverseProxy(req.Params["username"], target); err != nil {
			return "", err
		}
		return "reverse proxy updated", nil

	case "site.http2":
		if err := site.SetHttp2(req.Params["username"], req.Params["enabled"] == "true"); err != nil {
			return "", err
		}
		return "http2 updated", nil

	case "site.http3":
		if err := site.SetHttp3(req.Params["username"], req.Params["enabled"] == "true"); err != nil {
			return "", err
		}
		return "http3 updated", nil

	case "site.compression":
		if err := site.SetCompression(req.Params["username"], req.Params["mode"], req.Params["cache"] == "true"); err != nil {
			return "", err
		}
		return "compression updated", nil

	case "site.pagecache":
		ttl, err := strconv.Atoi(req.Params["ttl"])
		if err != nil {
			return "", fmt.Errorf("invalid page cache TTL")
		}
		if err := site.SetPageCache(req.Params["username"], ttl); err != nil {
			return "", err
		}
		return "page cache updated", nil

	case "site.env-vars":
		if err := site.SetEnvVariables(req.Params["username"], req.Params["basepath"], req.Params["variables"]); err != nil {
			return "", err
		}
		return "environment variables updated", nil

	case "site.composer":
		out, err := site.RunComposer(req.Params["username"], req.Params["action"])
		if err != nil {
			return out, err
		}
		return out, nil

	case "site.canonical-host":
		if err := site.SetCanonicalHost(req.Params["username"], req.Params["host"]); err != nil {
			return "", err
		}
		return "preferred domain updated", nil

	case "site.waf-filter":
		if err := site.SetWafFilter(req.Params["username"], req.Params["ips"]); err != nil {
			return "", err
		}
		return "request filter updated", nil

	case "site.preview":
		port, err := strconv.Atoi(req.Params["port"])
		if err != nil { return "", err }
		if err := site.SetPreview(siteFromParams(req.Params), port); err != nil { return "", err }
		return "preview updated", nil

	case "site.maintenance":
		bypass, err := site.ParseBypassIps(req.Params["bypass_ips"])
		if err != nil { return "", err }
		if err := site.SetMaintenanceMode(req.Params["username"], req.Params["enabled"] == "true", bypass); err != nil {
			return "", err
		}
		return "maintenance mode updated", nil

	case "site.suspend":
		if err := site.SetSuspended(req.Params["username"], req.Params["enabled"] == "true"); err != nil {
			return "", err
		}
		return "site suspension updated", nil

	case "site.error-pages":
		pages, err := site.ParseErrorPages(req.Params["pages"])
		if err != nil { return "", err }
		if err := site.SetErrorPages(req.Params["username"], pages); err != nil {
			return "", err
		}
		return "error pages updated", nil

	case "site.redirects":
		rules, err := site.ParseRedirects(req.Params["redirects"])
		if err != nil { return "", err }
		if err := site.SetRedirects(req.Params["username"], rules); err != nil {
			return "", err
		}
		return "redirects updated", nil

	case "site.bandwidth":
		days, err := strconv.Atoi(req.Params["days"])
		if err != nil {
			return "", fmt.Errorf("invalid bandwidth period: %w", err)
		}
		out, err := site.BandwidthJSON(req.Params["username"], days)
		if err != nil { return "", err }
		return out, nil

	// ── Spikster password reset ───────────────────────────────────────────────
	case "server.root-reset":
		err := site.ResetSpiksterPassword(req.Params["new_pass"])
		if err != nil { return "", err }
		return "password reset", nil

	// ── Panel domain ──────────────────────────────────────────────────────────
	case "panel.domain-add":
		err := site.AddPanelDomain(req.Params["domain"])
		if err != nil { return "", err }
		return "panel domain added", nil

	case "panel.domain-remove":
		if err := site.RemovePanelDomain(); err != nil { return "", err }
		return "panel domain removed", nil

	case "panel.domain-ssl":
		err := site.EnablePanelSSL(req.Params["domain"])
		if err != nil { return "", err }
		return "panel ssl enabled", nil

	// ── Node.js ───────────────────────────────────────────────────────────────
	case "site.node-app":
		out, err := site.RunNodeApp(req.Params["username"], req.Params["action"], req.Params["script"], req.Params["port"])
		if err != nil { return out, err }
		return out, nil

	// ── Python ────────────────────────────────────────────────────────────────
	case "site.python-app":
		out, err := site.RunPythonApp(req.Params["username"], req.Params["action"], req.Params["script"], req.Params["port"])
		if err != nil { return out, err }
		return out, nil

	// ── Ruby ──────────────────────────────────────────────────────────────────
	case "site.ruby-app":
		out, err := site.RunRubyApp(req.Params["username"], req.Params["action"], req.Params["script"], req.Params["port"])
		if err != nil { return out, err }
		return out, nil

	// ── .NET ──────────────────────────────────────────────────────────────────
	case "site.dotnet-app":
		out, err := site.RunDotNetApp(req.Params["username"], req.Params["action"], req.Params["script"], req.Params["port"])
		if err != nil { return out, err }
		return out, nil

	// ── Queue worker ─────────────────────────────────────────────────────────
	case "site.queue-worker":
		out, err := site.RunQueueWorker(req.Params["username"], req.Params["action"], req.Params["queue"], req.Params["processes"])
		if err != nil { return out, err }
		return out, nil

	// ── Backup ───────────────────────────────────────────────────────────────
	case "backup.create":
		p := req.Params
		r := backup.BackupRequest{
			SiteID: p["site_id"], Username: p["username"],
			DBName: p["db_name"], DBPass: p["db_pass"], DBRoot: p["db_root"],
			SiteRoot: p["site_root"],
		}
		path, err := backup.CreateFull(r)
		if err != nil { return "", err }
		return path, nil

	case "backup.encrypt":
		path, err := backup.EncryptBackup(req.Params["filepath"], req.Params["password"])
		if err != nil { return "", err }
		return path, nil

	case "backup.checksum":
		sum, err := backup.Checksum(req.Params["filepath"])
		if err != nil { return "", err }
		return sum, nil

	case "backup.decrypt":
		path, err := backup.DecryptBackup(req.Params["filepath"], req.Params["password"])
		if err != nil { return "", err }
		return path, nil

	case "backup.restore":
		p := req.Params
		files, database := backup.RestoreFlags(p)
		r := backup.RestoreRequest{
			ArchivePath: p["archive"], Username: p["username"],
			DBName: p["db_name"], DBRoot: p["db_root"], SiteRoot: p["site_root"],
			RestoreFiles: files, RestoreDatabase: database,
			ReplayFrom: p["replay_from"], ReplayTo: p["replay_to"],
		}
		if err := backup.Restore(r); err != nil { return "", err }
		return "restored", nil

	case "backup.upload-s3":
		p := req.Params
		params := backup.UploadS3Params{
			FilePath:     p["filepath"],
			Bucket:       p["bucket"],
			Region:       p["region"],
			AccessKey:    p["access_key"],
			SecretKey:    p["secret_key"],
			S3Key:        p["s3_key"],
			Endpoint:     p["endpoint"],
			StorageClass: p["storage_class"],
		}
		if err := backup.UploadToS3(params); err != nil { return "", err }
		return "uploaded to s3", nil

	case "backup.upload-ftp":
		p := req.Params
		params := backup.UploadFTPParams{
			FilePath:   p["filepath"],
			FileName:   p["filename"],
			Host:       p["host"],
			Port:       p["port"],
			Username:   p["username"],
			Password:   p["password"],
			RemotePath: p["remote_path"],
			Passive:    true,
		}
		if f := p["passive"]; f == "false" || f == "0" {
			params.Passive = false
		}
		if err := backup.UploadToFTP(params); err != nil { return "", err }
		return "uploaded to ftp", nil

	// ── FTP ───────────────────────────────────────────────────────────────────
	case "ftp.create":
		p := req.Params
		u := ftp.FTPUser{Username: p["username"], Password: p["password"], HomeDir: p["home_dir"]}
		if err := ftp.CreateUser(u); err != nil { return "", err }
		return "ftp user created", nil

	case "ftp.update-password":
		if err := ftp.UpdatePassword(req.Params["username"], req.Params["password"]); err != nil { return "", err }
		return "ftp password updated", nil

	case "ftp.delete":
		if err := ftp.DeleteUser(req.Params["username"]); err != nil { return "", err }
		return "ftp user deleted", nil

	case "ftp.disk-usage":
		usage, err := ftp.GetDiskUsage(req.Params["username"])
		if err != nil { return "", err }
		enc, _ := json.Marshal(usage)
		return string(enc), nil

	case "ftp.update-quota":
		quotaMB := 0
		if q := req.Params["quota_mb"]; q != "" {
			if n, err := strconv.Atoi(q); err == nil {
				quotaMB = n
			}
		}
		if err := ftp.UpdateQuota(req.Params["username"], quotaMB); err != nil { return "", err }
		return "ftp quota updated", nil

	case "ftp.test":
		if err := ftp.TestConnection(req.Params["username"], req.Params["password"]); err != nil { return "", err }
		return "ftp connection ok", nil


	// ── Server utils ─────────────────────────────────────────────────────────
	case "server.fail2ban-list":
		out, err := server.Fail2banList()
		if err != nil { return "", err }
		return out, nil

	case "server.fail2ban-status":
		out, err := server.Fail2banStatus(req.Params["jail"])
		if err != nil { return "", err }
		return out, nil

	case "server.package-list":
		out, err := server.PackageList()
		if err != nil { return "", err }
		return out, nil

	case "server.package-install":
		if err := server.PackageInstall(req.Params["package"]); err != nil { return "", err }
		return "installed", nil

	case "server.package-remove":
		if err := server.PackageRemove(req.Params["package"]); err != nil { return "", err }
		return "removed", nil

	case "server.firewall-allow-rdp":
		if err := server.FirewallAllowRdp(); err != nil { return "", err }
		return "port 3389 open", nil


	// ── Email management ──────────────────────────────────────────────────────
	case "email.create":
		p := req.Params
		quota := 0
		if q := p["quota_mb"]; q != "" {
			if n, err := strconv.Atoi(q); err == nil {
				quota = n
			}
		}
		a := email.Account{
			Domain: p["domain"], Username: p["username"],
			Email: p["email"], PasswordHash: p["password_hash"], QuotaMB: quota,
		}
		if err := email.Create(a); err != nil { return "", err }
		return "email account created", nil

	case "email.delete":
		p := req.Params
		a := email.Account{Domain: p["domain"], Username: p["username"], Email: p["email"]}
		if err := email.Delete(a); err != nil { return "", err }
		return "email account deleted", nil

	case "email.update-password":
		if err := email.UpdatePassword(req.Params["email"], req.Params["password_hash"]); err != nil { return "", err }
		return "email password updated", nil

	case "email.update-quota":
		quota := 0
		if q := req.Params["quota_mb"]; q != "" {
			if n, err := strconv.Atoi(q); err == nil {
				quota = n
			}
		}
		if err := email.UpdateQuota(req.Params["email"], quota); err != nil { return "", err }
		return "email quota updated", nil

	case "email.forwarder-create":
		if err := email.CreateForwarder(req.Params["source"], req.Params["destination"]); err != nil { return "", err }
		return "forwarder created", nil

	case "email.forwarder-delete":
		if err := email.DeleteForwarder(req.Params["source"]); err != nil { return "", err }
		return "forwarder deleted", nil

	case "email.alias-create":
		if err := email.CreateAlias(req.Params["alias"], req.Params["target"]); err != nil { return "", err }
		return "email alias created", nil

	case "email.alias-delete":
		if err := email.DeleteAlias(req.Params["alias"]); err != nil { return "", err }
		return "email alias deleted", nil

	case "email.mailing-list-create":
		members := []string{}
		for _, member := range strings.Split(req.Params["members"], ",") {
			if strings.TrimSpace(member) != "" {
				members = append(members, strings.TrimSpace(member))
			}
		}
		if err := email.CreateMailingList(req.Params["address"], members); err != nil { return "", err }
		return "mailing list created", nil

	case "email.mailing-list-delete":
		if err := email.DeleteMailingList(req.Params["address"]); err != nil { return "", err }
		return "mailing list deleted", nil

	case "email.dkim-setup":
		result, err := email.SetupDKIM(req.Params["domain"], req.Params["selector"])
		if err != nil { return "", err }
		enc, _ := json.Marshal(result)
		return string(enc), nil

	case "email.autoresponder-update":
		p := req.Params
		par := email.AutoresponderParams{
			Domain: p["domain"], Username: p["username"],
			Enabled: p["enabled"] == "true",
			Subject: p["subject"], Message: p["message"],
			StartDate: p["start_date"], EndDate: p["end_date"],
		}
		if err := email.UpdateAutoresponder(par); err != nil { return "", err }
		return "autoresponder updated", nil

	case "email.acl-setup":
		if err := email.SetupAcl(); err != nil { return "", err }
		return "mailbox acl configured", nil

	case "email.acl-set":
		p := req.Params
		if err := email.SetAcl(p["owner"], p["delegate"], p["access"]); err != nil { return "", err }
		return "mailbox acl saved", nil

	case "email.acl-delete":
		p := req.Params
		if err := email.DeleteAcl(p["owner"], p["delegate"]); err != nil { return "", err }
		return "mailbox acl removed", nil

	case "email.master-password-set":
		p := req.Params
		if err := email.SetMasterPassword(p["email"], p["password_hash"]); err != nil { return "", err }
		return "master password saved", nil

	case "email.roundcube-install":
		p := req.Params
		par := email.RoundcubeParams{
			Domain: p["domain"], SiteRoot: p["site_root"],
			DBName: p["db_name"], DBUser: p["db_user"], DBPass: p["db_pass"],
			PHP: p["php"],
		}
		if err := email.InstallRoundcube(par); err != nil { return "", err }
		return "roundcube installed", nil

	case "email.dav-setup":
		if err := email.SetupDav(); err != nil { return "", err }
		if domain := strings.TrimSpace(req.Params["domain"]); domain != "" {
			if err := email.SetupDavDiscovery(domain); err != nil { return "", err }
		}
		return "caldav and carddav configured", nil

	case "email.dav-provision":
		p := req.Params
		users := []string{}
		for _, user := range strings.Split(p["users"], ",") {
			if strings.TrimSpace(user) != "" {
				users = append(users, strings.TrimSpace(user))
			}
		}
		if err := email.ProvisionDav(p["domain"], users); err != nil { return "", err }
		return "caldav mailboxes provisioned", nil

	case "email.protocol-set":
		p := req.Params
		if err := email.SetProtocols(p["imap"] == "true", p["pop3"] == "true", p["smtp"] == "true"); err != nil { return "", err }
		return "mail protocols configured", nil

	case "email.mail-tls-setup":
		if err := email.SetupMailTls(req.Params["domain"]); err != nil { return "", err }
		return "mail tls configured", nil

	case "email.set-filters":
		p := req.Params
		par := email.SpamFilterParams{
			Domain:           p["domain"],
			SpamAction:       p["spam_action"],
			SpamScore:        p["spam_score"],
			VirusAction:      p["virus_action"],
			RejectSpam:       p["reject_spam"] == "true",
			RejectPhishing:   p["reject_phishing"] == "true",
			EnableDkimCheck:  p["enable_dkim_check"] == "true",
			EnableSpfCheck:   p["enable_spf_check"] == "true",
			EnableDmarcCheck: p["enable_dmarc_check"] == "true",
		}
		if err := email.SetFilters(par); err != nil { return "", err }
		return "spam filters updated", nil

	case "email.queue-list":
		out, err := email.QueueList(req.Params["filter"])
		if err != nil { return "", err }
		return out, nil

	case "email.queue-retry":
		if err := email.QueueRetry(req.Params["queue_id"]); err != nil { return "", err }
		return "queue retry triggered", nil

	case "email.queue-hold":
		if err := email.QueueHold(req.Params["queue_id"]); err != nil { return "", err }
		return "queue item held", nil

	case "email.queue-release":
		if err := email.QueueRelease(req.Params["queue_id"]); err != nil { return "", err }
		return "queue item released", nil

	case "email.queue-delete":
		if err := email.QueueDelete(req.Params["queue_id"]); err != nil { return "", err }
		return "queue item deleted", nil

	case "email.queue-trace":
		out, err := email.QueueTrace(req.Params["queue_id"])
		if err != nil { return "", err }
		return out, nil

	case "email.ip-reputation":
		out, err := email.IPReputation(req.Params["ip"])
		if err != nil { return "", err }
		return out, nil

	// ── WordPress WP-CLI ────────────────────────────────────────────────────
	case "site.wp-cli":
		out, err := wordpress.ExecReadOnly(
			req.Params["username"],
			req.Params["path"],
			req.Params["command"],
		)
		if err != nil { return "", err }
		return out, nil

	case "site.wp-domain-replace":
		out, backup, err := wordpress.DomainReplace(
			req.Params["username"],
			req.Params["path"],
			req.Params["from"],
			req.Params["to"],
			req.Params["apply"] == "1",
		)
		if backup != "" {
			return out + "\nBackup: " + backup, err
		}
		return out, err

	case "site.wp-staging-create":
		out, err := wordpress.StagingCreate(wordpress.StagingCreateParams{
			Username:   req.Params["username"],
			SourcePath: req.Params["source_path"],
			Path:       req.Params["path"],
			Database:   req.Params["database"],
			From:       req.Params["from"],
			To:         req.Params["to"],
		})
		return out, err

	case "site.wp-staging-push":
		out, err := wordpress.StagingPush(wordpress.StagingPushParams{
			Username:    req.Params["username"],
			Path:        req.Params["path"],
			StagingPath: req.Params["staging_path"],
			Parts:       req.Params["parts"],
			From:        req.Params["from"],
			To:          req.Params["to"],
		})
		return out, err

	case "site.wp-staging-delete":
		return wordpress.StagingDelete(req.Params["username"], req.Params["path"])

	case "email.log-tail":
		lines := 100
		if n, err := strconv.Atoi(req.Params["lines"]); err == nil && n > 0 {
			lines = n
		}
		out, err := email.LogTail(lines)
		if err != nil { return "", err }
		return out, nil

	case "email.quarantine-list":
		out, err := email.QuarantineList(req.Params["domain"], req.Params["filter"])
		if err != nil { return "", err }
		return out, nil

	case "email.quarantine-view":
		out, err := email.QuarantineView(req.Params["id"])
		if err != nil { return "", err }
		return out, nil

	case "email.quarantine-release":
		if err := email.QuarantineRelease(req.Params["id"]); err != nil { return "", err }
		return "quarantine item released", nil

	case "email.quarantine-delete":
		if err := email.QuarantineDelete(req.Params["id"]); err != nil { return "", err }
		return "quarantine item deleted", nil

	// ── Fail2ban management ───────────────────────────────────────────────────
	case "fail2ban.ban":
		ip := req.Params["ip"]
		if net.ParseIP(ip) == nil {
			return "", fmt.Errorf("invalid IP address: %q", ip)
		}
		if err := server.Fail2banBan(ip, req.Params["jail"]); err != nil { return "", err }
		return "ip banned", nil

	case "fail2ban.unban":
		ip := req.Params["ip"]
		if net.ParseIP(ip) == nil {
			return "", fmt.Errorf("invalid IP address: %q", ip)
		}
		if err := server.Fail2banUnban(ip, req.Params["jail"]); err != nil { return "", err }
		return "ip unbanned", nil

	case "fail2ban.whitelist":
		ip := req.Params["ip"]
		if net.ParseIP(ip) == nil {
			return "", fmt.Errorf("invalid IP address: %q", ip)
		}
		if err := server.Fail2banWhitelist(ip); err != nil { return "", err }
		return "ip whitelisted", nil

	// ── File operations ──────────────────────────────────────────────────────
	case "file.delete-dir":
		if err := server.DeleteDirectory(req.Params["path"]); err != nil { return "", err }
		return "directory deleted", nil

	case "file.upload":
		content := req.Params["content"]
		if len(content) > 100*1024*1024 { // 100MB limit
			return "", fmt.Errorf("file too large: %d bytes", len(content))
		}
		if err := server.UploadFile(req.Params["path"], []byte(content)); err != nil { return "", err }
		return "file uploaded", nil

	case "file.chown":
		if err := server.ChangeOwnership(req.Params["path"], req.Params["owner"], req.Params["group"]); err != nil { return "", err }
		return "ownership changed", nil

	case "file.chmod":
		mode := os.FileMode(0644)
		if m := req.Params["mode"]; m != "" {
			if n, err := strconv.ParseUint(m, 8, 32); err == nil {
				mode = os.FileMode(n) & 0777 // strip setuid/setgid/sticky
			}
		}
		if err := server.SetPermissions(req.Params["path"], mode); err != nil { return "", err }
		return "permissions set", nil

	// ── Log rotation ─────────────────────────────────────────────────────────
	case "log.rotate":
		day := req.Params["day"]
		if day == "" {
			day = fmt.Sprintf("%d", int(time.Now().Weekday()))
		}
		// Validate day is numeric to prevent path traversal
		if _, err := strconv.Atoi(day); err != nil {
			return "", fmt.Errorf("invalid day parameter: must be numeric")
		}
		out, err := server.LogRotate(day)
		if err != nil { return "", err }
		return out, nil


	// ── Module API (whitelisted actions for module handlers) ──────────────────
	case "module.exec":
		username := req.Params["username"]
		command := req.Params["command"]
		if command == "" {
			return "", fmt.Errorf("module.exec: command is required")
		}
		return site.ExecCommand(username, command)

	case "module.file.read":
		path := req.Params["path"]
		if !strings.HasPrefix(filepath.Clean(path), "/home/") {
			return "", fmt.Errorf("module.file.read: path must be under /home/")
		}
		data, err := os.ReadFile(path)
		if err != nil {
			return "", fmt.Errorf("module.file.read: %w", err)
		}
		if len(data) > 10*1024*1024 {
			return "", fmt.Errorf("module.file.read: file exceeds 10MB limit")
		}
		return string(data), nil

	case "module.file.write":
		path := req.Params["path"]
		if !strings.HasPrefix(filepath.Clean(path), "/home/") {
			return "", fmt.Errorf("module.file.write: path must be under /home/")
		}
		if err := os.WriteFile(path, []byte(req.Params["content"]), 0644); err != nil {
			return "", fmt.Errorf("module.file.write: %w", err)
		}
		return "file written", nil

	case "module.file.chown":
		if err := server.ChangeOwnership(req.Params["path"], req.Params["owner"], req.Params["group"]); err != nil {
			return "", err
		}
		return "ownership changed", nil

	case "module.mysql.query":
		sql := strings.TrimSpace(req.Params["sql"])
		upper := strings.ToUpper(sql)
		if !strings.HasPrefix(upper, "SELECT") {
			return "", fmt.Errorf("module.mysql.query: only SELECT queries are allowed")
		}
		cnf := fmt.Sprintf("[client]\nuser=root\npassword=%s\n", req.Params["db_root"])
		tmp, err := os.CreateTemp("", "spikster-mod-mysql-*.cnf")
		if err != nil {
			return "", err
		}
		defer os.Remove(tmp.Name())
		tmp.WriteString(cnf)
		tmp.Close()
		os.Chmod(tmp.Name(), 0600)
		out, err := exec.Command("mysql", "--defaults-extra-file="+tmp.Name(), "-e", sql).CombinedOutput()
		if err != nil {
			return "", fmt.Errorf("module.mysql.query: %s", strings.TrimSpace(string(out)))
		}
		return string(out), nil

	case "module.nginx.reload":
		out, err := exec.Command("systemctl", "reload", "nginx").CombinedOutput()
		if err != nil {
			return "", fmt.Errorf("nginx reload: %s", strings.TrimSpace(string(out)))
		}
		return "nginx reloaded", nil

	case "module.cron.read":
		return cron.Read()

	case "module.cron.write":
		if err := cron.Write(req.Params["content"]); err != nil {
			return "", err
		}
		return "cron updated", nil

	// ── Module handler fallback ───────────────────────────────────────────────
	default:
		out, err := modulehost.Dispatch(req.Action, req.Params)
		if err != nil && strings.Contains(err.Error(), "no module handler for action") {
			return "", fmt.Errorf("unknown action: %s", req.Action)
		}
		return out, err
	}
}

var allowedServices = map[string]bool{
	"nginx": true, "mysql": true, "redis-server": true,
	"fail2ban": true, "php8.2-fpm": true, "php8.3-fpm": true, "php8.4-fpm": true,
}

func systemctlAction(action, service string) (string, error) {
	if !allowedServices[service] {
		return "", fmt.Errorf("service not allowed: %s", service)
	}
	switch action {
	case "restart", "start", "stop", "reload", "status":
	default:
		return "", fmt.Errorf("action not allowed: %s", action)
	}
	out, err := exec.Command("systemctl", action, service).CombinedOutput()
	return string(out), err
}

func safeProcessName(name string) bool {
	if len(name) == 0 || len(name) > 64 {
		return false
	}
	for _, c := range name {
		if !((c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') ||
			(c >= '0' && c <= '9') || c == '_' || c == '-') {
			return false
		}
	}
	return true
}

func siteFromParams(p map[string]string) site.Site {
	return site.Site{
		ID:       p["id"],
		Domain:   p["domain"],
		Username: p["username"],
		Password: p["password"],
		DBName:   p["db_name"],
		DBPass:   p["db_pass"],
		DBRoot:   p["db_root"],
		PHP:               p["php"],
		Basepath:          p["basepath"],
		NginxConfig:       p["nginx_config"],
		PHPMemoryLimit:    p["php_memory_limit"],
		PHPUploadMaxSize:  p["php_upload_max_filesize"],
		PHPMaxExecTime:    p["php_max_execution_time"],
		PHPMaxInputVars:   p["php_max_input_vars"],
		PHPPostMaxSize:    p["php_post_max_size"],
		UploadLimitLine:   site.UploadLimitLine(p["nginx_upload_limit"]),
		RequestTimeoutLine: site.RequestTimeoutLine(requestTimeoutFromParams(p)),
	}
}

func requestTimeoutFromParams(p map[string]string) int {
	timeout, err := strconv.Atoi(strings.TrimSpace(p["nginx_request_timeout"]))
	if err != nil {
		return 0
	}
	return timeout
}
