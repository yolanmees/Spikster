<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;

/**
 * DaemonService
 *
 * Communicates with the local spikster Go daemon via Unix socket.
 * Used for service management on the panel server itself.
 * For remote servers, use SSHService instead.
 */
class DaemonService
{
    protected string $socketPath = '/var/run/spikster.sock';

    /** @var list<string> */
    protected array $allowedServices = [
        'nginx', 'mysql', 'redis-server',
        'fail2ban', 'php8.2-fpm', 'php8.3-fpm', 'php8.4-fpm',
    ];

    /**
     * Send a request to the daemon.
     */
    /** @param array<string, mixed> $params
     * @return array<string, mixed> */
    public function send(string $action, array $params = []): array
    {
        $startTime = microtime(true);

        Log::info('DaemonService: sending request', [
            'action' => $action,
            'params_keys' => array_keys($params),
        ]);

        if (! file_exists($this->socketPath)) {
            Log::error('DaemonService: socket file not found', [
                'socket_path' => $this->socketPath,
                'action' => $action,
            ]);
            throw new \Exception('Spikster daemon is not running.');
        }

        $socket = @stream_socket_client("unix://{$this->socketPath}", $errno, $errstr, 10);

        if (! $socket) {
            Log::error('DaemonService: connection failed', [
                'socket_path' => $this->socketPath,
                'errno' => $errno,
                'errstr' => $errstr,
                'action' => $action,
            ]);
            throw new \Exception("Cannot connect to daemon: {$errstr}");
        }

        stream_set_timeout($socket, 60);

        $token = config('spikster.daemon_token');

        if (empty($token)) {
            Log::warning('DaemonService: empty daemon token in config');
        }

        fwrite($socket, "TOKEN {$token}\n");

        $payload = json_encode(['action' => $action, 'params' => empty($params) ? (object) [] : $params]);
        fwrite($socket, (string) $payload);
        stream_socket_shutdown($socket, STREAM_SHUT_WR);

        $response = '';
        $chunkCount = 0;
        $readTimeout = false;

        while (! feof($socket)) {
            $chunk = @fread($socket, 4096);

            if ($chunk === false) {
                $meta = stream_get_meta_data($socket);
                if ($meta['timed_out']) {
                    $readTimeout = true;
                    Log::error('DaemonService: socket read timed out after 60s', [
                        'action' => $action,
                        'bytes_read' => strlen($response),
                        'chunks_read' => $chunkCount,
                    ]);
                }
                break;
            }

            if ($chunk === '') {
                break;
            }

            $response .= $chunk;
            $chunkCount++;
        }
        fclose($socket);

        $elapsed = round((microtime(true) - $startTime) * 1000);

        if ($readTimeout) {
            Log::error('DaemonService: daemon did not respond in time', [
                'action' => $action,
                'elapsed_ms' => $elapsed,
                'partial_response' => $this->redactSensitive(substr($response, 0, 500)),
            ]);
            throw new \Exception('Daemon did not respond in time (60s timeout). The server may be overloaded.');
        }

        if ($response === '') {
            Log::error('DaemonService: empty response', [
                'action' => $action,
                'elapsed_ms' => $elapsed,
            ]);
            throw new \Exception('Daemon returned an empty response.');
        }

        $decoded = json_decode($response, true);

        if (! $decoded) {
            Log::error('DaemonService: invalid JSON response', [
                'action' => $action,
                'elapsed_ms' => $elapsed,
                'raw_response' => $this->redactSensitive(substr($response, 0, 1000)),
            ]);
            throw new \Exception('Invalid response from daemon.');
        }

        $success = $decoded['success'] ?? false;
        $error = $decoded['error'] ?? '';

        Log::info('DaemonService: request completed', [
            'action' => $action,
            'elapsed_ms' => $elapsed,
            'success' => $success,
            'error' => $error,
        ]);

        if (! $success && $error) {
            Log::error('DaemonService: daemon returned error', [
                'action' => $action,
                'error' => $error,
                'output' => $decoded['output'] ?? '',
            ]);
        }

        return $decoded;
    }

    /**
     * Restart a service.
     */
    public function restart(string $service): bool
    {
        $this->guardService($service);
        $result = $this->send('restart', ['service' => $service]);

        return $result['success'] ?? false;
    }

    /**
     * Start a service.
     */
    public function start(string $service): bool
    {
        $this->guardService($service);
        $result = $this->send('start', ['service' => $service]);

        return $result['success'] ?? false;
    }

    /**
     * Stop a service.
     */
    public function stop(string $service): bool
    {
        $this->guardService($service);
        $result = $this->send('stop', ['service' => $service]);

        return $result['success'] ?? false;
    }

    /**
     * Get service status.
     */
    public function status(string $service): string
    {
        $this->guardService($service);
        $result = $this->send('status', ['service' => $service]);

        return $result['output'] ?? 'unknown';
    }

    /**
     * Check if daemon is reachable.
     */
    public function isAvailable(): bool
    {
        try {
            $this->send('status', ['service' => 'nginx']);

            return true;
        } catch (\Exception) {
            return false;
        }
    }

    protected function guardService(string $service): void
    {
        if (! in_array($service, $this->allowedServices)) {
            throw new \InvalidArgumentException("Service not allowed: {$service}");
        }
    }

    // ─── Site management ──────────────────────────────────────────────────────

    /** @param array<string, mixed> $params */
    public function createSite(array $params): bool
    {
        return $this->send('site.create', $params)['success'] ?? false;
    }

    /**
     * Copy web files and the database of an existing site into a new site.
     */
    /** @param array<string, mixed> $params */
    public function cloneSite(array $params): bool
    {
        return $this->send('site.clone', $params)['success'] ?? false;
    }

    /** @param array<string, mixed> $params */
    public function deleteSite(array $params): bool
    {
        return $this->send('site.delete', $params)['success'] ?? false;
    }

    public function updateSitePHP(string $username, string $oldPHP, string $newPHP): bool
    {
        return $this->send('site.update-php', compact('username', 'oldPHP', 'newPHP'))['success'] ?? false;
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    public function updateSitePHPSettings(Site $site, ?array $values = null): bool
    {
        $values ??= [
            'php_memory_limit' => $site->php_memory_limit ?? '',
            'php_upload_max_filesize' => $site->php_upload_max_filesize ?? '',
            'php_max_execution_time' => $site->php_max_execution_time ?? '',
            'php_max_input_vars' => $site->php_max_input_vars ?? '',
            'php_post_max_size' => $site->php_post_max_size ?? '',
        ];

        return $this->send('site.php-settings', [
            'id' => $site->site_id,
            'domain' => $site->domain,
            'username' => $site->username,
            'password' => $site->password,
            'db_name' => $site->username,
            'db_pass' => $site->database,
            'db_root' => $site->server->database ?? '',
            'php' => $site->php,
            'basepath' => $site->basepath ?? '',
            'php_memory_limit' => $values['php_memory_limit'] ?? '',
            'php_upload_max_filesize' => $values['php_upload_max_filesize'] ?? '',
            'php_max_execution_time' => $values['php_max_execution_time'] ?? '',
            'php_max_input_vars' => $values['php_max_input_vars'] ?? '',
            'php_post_max_size' => $values['php_post_max_size'] ?? '',
        ])['success'] ?? false;
    }

    public function updateSiteNginxConfig(Site $site): bool
    {
        return $this->send('site.nginx-config', [
            'id' => $site->site_id,
            'domain' => $site->domain,
            'username' => $site->username,
            'password' => $site->password,
            'db_name' => $site->username,
            'db_pass' => $site->database,
            'db_root' => $site->server->database ?? '',
            'php' => $site->php,
            'basepath' => $site->basepath ?? '',
            'nginx_config' => $site->nginx ?? '',
        ])['success'] ?? false;
    }

    public function setHttpsRedirect(string $username, bool $enabled): bool
    {
        return $this->send('site.https-redirect', [
            'username' => $username,
            'enabled' => $enabled ? 'true' : 'false',
        ])['success'] ?? false;
    }

    public function setHsts(string $username, bool $enabled, int $maxAge = HstsService::DEFAULT_MAX_AGE): bool
    {
        return $this->send('site.hsts', [
            'username' => $username,
            'enabled' => $enabled ? 'true' : 'false',
            'max_age' => (string) $maxAge,
        ])['success'] ?? false;
    }

    public function setOpcache(string $username, string $php, bool $enabled): bool
    {
        return $this->send('site.opcache', [
            'username' => $username,
            'php' => $php,
            'enabled' => $enabled ? 'true' : 'false',
        ])['success'] ?? false;
    }

    /**
     * Run a fixed Composer action in the site root. The daemon allowlists
     * the action before it builds the command.
     */
    /** @return array<string, mixed> */
    public function runComposer(string $username, string $action): array
    {
        return $this->send('site.composer', [
            'username' => $username,
            'action' => $action,
        ]);
    }

    /**
     * Start or stop a Node.js app for one site. The daemon allowlists both
     * actions and validates the script name before it builds a shell command.
     */
    /** @return array<string, mixed> */
    public function runNodeApp(string $username, string $action, string $script = '', int $port = 3000): array
    {
        return $this->send('site.node-app', [
            'username' => $username,
            'action' => $action,
            'script' => $script,
            'port' => (string) $port,
        ]);
    }

    /**
     * Start or stop a Python app for one site. The daemon allowlists both
     * actions and validates the script name before it builds a shell command.
     */
    /** @return array<string, mixed> */
    public function runPythonApp(string $username, string $action, string $script = '', int $port = 8000): array
    {
        return $this->send('site.python-app', [
            'username' => $username,
            'action' => $action,
            'script' => $script,
            'port' => (string) $port,
        ]);
    }

    /**
     * Start or stop a Ruby app for one site. The daemon allowlists both
     * actions and validates the rackup file name before it builds a shell
     * command.
     */
    /** @return array<string, mixed> */
    public function runRubyApp(string $username, string $action, string $script = '', int $port = 9292): array
    {
        return $this->send('site.ruby-app', [
            'username' => $username,
            'action' => $action,
            'script' => $script,
            'port' => (string) $port,
        ]);
    }

    /**
     * Start or stop a .NET app for one site. The daemon allowlists both
     * actions and validates the dll name before it builds a shell command.
     */
    /** @return array<string, mixed> */
    public function runDotNetApp(string $username, string $action, string $script = '', int $port = 5080): array
    {
        return $this->send('site.dotnet-app', [
            'username' => $username,
            'action' => $action,
            'script' => $script,
            'port' => (string) $port,
        ]);
    }

    /**
     * Start or stop queue workers for one site. The daemon allowlists both
     * actions and validates the queue name and process count before it writes
     * a supervisor program.
     */
    /** @return array<string, mixed> */
    public function runQueueWorker(string $username, string $action, string $queue = '', int $processes = 1): array
    {
        return $this->send('site.queue-worker', [
            'username' => $username,
            'action' => $action,
            'queue' => $queue,
            'processes' => (string) $processes,
        ]);
    }

    /**
     * Reload the PHP FPM service that serves one site pool.
     */
    public function reloadSitePHP(string $username, string $php): bool
    {
        return $this->send('site.php-reload', [
            'username' => $username,
            'php' => $php,
        ])['success'] ?? false;
    }

    public function installPhpVersion(string $version): bool
    {
        return $this->send('server.php-install', [
            'version' => $version,
        ])['success'] ?? false;
    }

    public function removePhpVersion(string $version): bool
    {
        return $this->send('server.php-remove', [
            'version' => $version,
        ])['success'] ?? false;
    }

    public function setMinTlsVersion(string $username, ?string $version): bool
    {
        return $this->send('site.min-tls', [
            'username' => $username,
            'version' => $version ?? '',
        ])['success'] ?? false;
    }

    /**
     * Read traffic totals from the site nginx access log.
     *
     * @return array{bytes_sent: int, requests: int, days: int, available: bool}
     */
    public function siteBandwidth(string $username, int $days = 30): array
    {
        if (! preg_match('/^[a-z][a-z0-9_]{1,31}$/', $username)) {
            throw new \InvalidArgumentException('Invalid site username.');
        }
        if ($days < 1 || $days > 90) {
            throw new \InvalidArgumentException('Bandwidth period must be 1 to 90 days.');
        }

        $result = $this->send('site.bandwidth', [
            'username' => $username,
            'days' => (string) $days,
        ]);

        $output = json_decode($result['output'] ?? '', true);

        if (! is_array($output)) {
            throw new \RuntimeException('Invalid bandwidth response from daemon.');
        }

        return [
            'bytes_sent' => (int) ($output['bytes_sent'] ?? 0),
            'requests' => (int) ($output['requests'] ?? 0),
            'days' => (int) ($output['days'] ?? $days),
            'available' => (bool) ($output['available'] ?? false),
        ];
    }

    public function setDirectoryListing(string $username, bool $enabled): bool
    {
        return $this->send('site.directory-listing', [
            'username' => $username,
            'enabled' => $enabled ? 'true' : 'false',
        ])['success'] ?? false;
    }

    public function setIndexOrder(string $username, string $order): bool
    {
        return $this->send('site.index-order', [
            'username' => $username,
            'order' => $order,
        ])['success'] ?? false;
    }

    /**
     * Set custom response headers for a site. An empty list removes them all.
     *
     * @param  array<mixed>  $headers
     */
    public function setHttpHeaders(string $username, array $headers): bool
    {
        return $this->send('site.http-headers', [
            'username' => $username,
            'headers' => json_encode($headers, JSON_THROW_ON_ERROR),
        ])['success'] ?? false;
    }

    /**
     * Set extra nginx directives for a site. An empty list removes them all.
     *
     * @param  array<mixed>  $directives
     */
    public function setNginxDirectives(string $username, array $directives): bool
    {
        return $this->send('site.nginx-directives', [
            'username' => $username,
            'directives' => json_encode($directives, JSON_THROW_ON_ERROR),
        ])['success'] ?? false;
    }

    /**
     * Set custom MIME types for a site. An empty list removes them all.
     *
     * @param  array<mixed>  $types
     */
    public function setMimeTypes(string $username, array $types): bool
    {
        return $this->send('site.mime-types', [
            'username' => $username,
            'types' => json_encode($types, JSON_THROW_ON_ERROR),
        ])['success'] ?? false;
    }

    /**
     * Set safe rewrite rules for a site. An empty list removes them all.
     *
     * @param  array<mixed>  $rules
     */
    public function setRewriteRules(string $username, array $rules): bool
    {
        return $this->send('site.rewrite-rules', [
            'username' => $username,
            'rules' => json_encode($rules, JSON_THROW_ON_ERROR),
        ])['success'] ?? false;
    }

    /**
     * Set the nginx request body limit. An empty limit removes the override.
     */
    public function setNginxUploadLimit(string $username, string $limit): bool
    {
        return $this->send('site.nginx-upload-limit', [
            'username' => $username,
            'limit' => $limit,
        ])['success'] ?? false;
    }

    /**
     * Set the nginx request timeout in seconds. Zero removes the override.
     */
    public function setRequestTimeout(string $username, int $seconds): bool
    {
        return $this->send('site.request-timeout', [
            'username' => $username,
            'timeout' => (string) $seconds,
        ])['success'] ?? false;
    }

    /**
     * Set CORS headers for a site. Empty lists remove the rule.
     *
     * @param  array<mixed>  $origins
     * @param  array<mixed>  $methods
     */
    public function setCors(string $username, array $origins, array $methods): bool
    {
        return $this->send('site.cors', [
            'username' => $username,
            'origins' => json_encode($origins, JSON_THROW_ON_ERROR),
            'methods' => json_encode($methods, JSON_THROW_ON_ERROR),
        ])['success'] ?? false;
    }

    /**
     * Set the reverse proxy headers for a site.
     */
    public function setProxyHeaders(string $username, bool $enabled): bool
    {
        return $this->send('site.proxy-headers', [
            'username' => $username,
            'enabled' => $enabled ? 'true' : 'false',
        ])['success'] ?? false;
    }

    /**
     * Point a site at a local app. An empty target removes the rule.
     */
    public function setReverseProxy(string $username, string $target): bool
    {
        return $this->send('site.reverse-proxy', [
            'username' => $username,
            'target' => $target,
        ])['success'] ?? false;
    }

    /**
     * Set the HTTP/2 flag on the site TLS vhost.
     */
    public function setHttp2(string $username, bool $enabled): bool
    {
        return $this->send('site.http2', [
            'username' => $username,
            'enabled' => $enabled ? 'true' : 'false',
        ])['success'] ?? false;
    }

    /**
     * Set the HTTP/3 flag on the site TLS vhost.
     */
    public function setHttp3(string $username, bool $enabled): bool
    {
        return $this->send('site.http3', [
            'username' => $username,
            'enabled' => $enabled ? 'true' : 'false',
        ])['success'] ?? false;
    }

    /**
     * Report whether the installed nginx build accepts QUIC listen lines.
     * A missing daemon never claims support, so the panel stays honest.
     */
    public function nginxSupportsQuic(): bool
    {
        try {
            $result = $this->send('nginx.quic-support');
        } catch (\Throwable) {
            return false;
        }

        return (bool) ($result['supported'] ?? false);
    }

    /**
     * Set compression mode and static asset browser cache for a site.
     */
    public function setCompression(string $username, string $mode, bool $browserCache): bool
    {
        return $this->send('site.compression', [
            'username' => $username,
            'mode' => $mode,
            'cache' => $browserCache ? 'true' : 'false',
        ])['success'] ?? false;
    }

    /**
     * Set the full page cache TTL for a site. Zero turns the cache off.
     */
    public function setPageCache(string $username, int $ttl): bool
    {
        return $this->send('site.pagecache', [
            'username' => $username,
            'ttl' => (string) $ttl,
        ])['success'] ?? false;
    }

    /**
     * Write the managed block in a site .env file. The variables argument is
     * a JSON list of key and value pairs.
     */
    public function setEnvVariables(string $username, string $basepath, string $variables): bool
    {
        return $this->send('site.env-vars', [
            'username' => $username,
            'basepath' => $basepath,
            'variables' => $variables,
        ])['success'] ?? false;
    }

    /**
     * Set the preferred host for a site. An empty host removes the rule.
     */
    public function setCanonicalHost(string $username, string $host): bool
    {
        return $this->send('site.canonical-host', [
            'username' => $username,
            'host' => $host,
        ])['success'] ?? false;
    }

    /**
     * Set the per site request filter. An empty list removes the deny rules.
     */
    /** @param list<string> $ips */
    public function setSiteWafFilter(string $username, array $ips): bool
    {
        return $this->send('site.waf-filter', [
            'username' => $username,
            'ips' => json_encode($ips, JSON_THROW_ON_ERROR),
        ])['success'] ?? false;
    }

    /**
     * Set a temporary preview vhost for a site. Port 0 removes the vhost.
     */
    public function setPreview(string $username, string $php, string $basepath, int $port): bool
    {
        return $this->send('site.preview', [
            'username' => $username,
            'php' => $php,
            'basepath' => $basepath,
            'port' => (string) $port,
        ])['success'] ?? false;
    }

    /**
     * @param  list<string>  $bypassIps  Client IPs that may open the site during maintenance.
     */
    public function setMaintenanceMode(string $username, bool $enabled, array $bypassIps = []): bool
    {
        return $this->send('site.maintenance', [
            'username' => $username,
            'enabled' => $enabled ? 'true' : 'false',
            'bypass_ips' => implode(',', $bypassIps),
        ])['success'] ?? false;
    }

    public function setSuspended(string $username, bool $suspended): bool
    {
        return $this->send('site.suspend', [
            'username' => $username,
            'enabled' => $suspended ? 'true' : 'false',
        ])['success'] ?? false;
    }

    /**
     * @param  array<int, string>  $pages  HTML body per HTTP status code.
     */
    public function setErrorPages(string $username, array $pages): bool
    {
        return $this->send('site.error-pages', [
            'username' => $username,
            'pages' => json_encode((object) $pages, JSON_THROW_ON_ERROR),
        ])['success'] ?? false;
    }

    /**
     * @param  list<array{source: string, target: string, type: int}>  $rules
     */
    public function setRedirects(string $username, array $rules): bool
    {
        return $this->send('site.redirects', [
            'username' => $username,
            'redirects' => json_encode($rules, JSON_THROW_ON_ERROR),
        ])['success'] ?? false;
    }

    public function updateSiteDomain(string $username, string $oldDomain, string $newDomain): bool
    {
        return $this->send('site.update-domain', compact('username', 'oldDomain', 'newDomain'))['success'] ?? false;
    }

    public function updateSiteBasepath(string $username, string $basepath): bool
    {
        return $this->send('site.update-basepath', compact('username', 'basepath'))['success'] ?? false;
    }

    public function setDocumentRoot(string $username, string $root): bool
    {
        return $this->send('site.document-root', compact('username', 'root'))['success'] ?? false;
    }

    public function enableSSL(string $username, string $domain): bool
    {
        return $this->send('site.ssl', compact('username', 'domain'))['success'] ?? false;
    }

    /**
     * Issue a fresh certificate even when a valid one is already installed.
     */
    public function replaceSSL(string $username, string $domain): bool
    {
        return $this->send('site.ssl-replace', compact('username', 'domain'))['success'] ?? false;
    }

    /**
     * Revoke the current certificate and issue a fresh one.
     */
    public function revokeSSL(string $username, string $domain): bool
    {
        return $this->send('site.ssl-revoke', compact('username', 'domain'))['success'] ?? false;
    }

    /**
     * Issue a wildcard certificate with Cloudflare DNS validation.
     * The token is sent over the local socket and written to a root only file.
     */
    public function issueWildcardSSL(string $username, string $domain, string $token): bool
    {
        return $this->send('site.ssl-wildcard', compact('username', 'domain', 'token'))['success'] ?? false;
    }

    /**
     * Renew a wildcard certificate with the saved certbot renewal config.
     * The Cloudflare token stays on the server and is never sent again.
     */
    public function renewWildcardSSL(string $domain): bool
    {
        return $this->send('site.ssl-wildcard-renew', compact('domain'))['success'] ?? false;
    }

    /**
     * Install a user supplied certificate chain and key for a site.
     */
    public function installCustomSSL(string $username, string $domain, string $certificate, string $chain, string $privateKey): bool
    {
        return $this->send('site.ssl-custom', [
            'username' => $username,
            'domain' => $domain,
            'certificate' => $certificate,
            'chain' => $chain,
            'private_key' => $privateKey,
        ])['success'] ?? false;
    }

    // ─── Alias management ─────────────────────────────────────────────────────

    public function createAlias(string $domain, string $username, string $php, string $basepath = ''): bool
    {
        return $this->send('alias.create', compact('domain', 'username', 'php', 'basepath'))['success'] ?? false;
    }

    public function deleteAlias(string $domain): bool
    {
        return $this->send('alias.delete', ['domain' => $domain])['success'] ?? false;
    }

    public function enableAliasSSL(string $domain): bool
    {
        return $this->send('alias.ssl', ['domain' => $domain])['success'] ?? false;
    }

    // ─── Parking page ────────────────────────────────────────────────────────

    public function parkDomain(string $domain): bool
    {
        return $this->send('domain.park', compact('domain'))['success'] ?? false;
    }

    public function unparkDomain(string $domain): bool
    {
        return $this->send('domain.unpark', compact('domain'))['success'] ?? false;
    }

    // ─── Cron management ──────────────────────────────────────────────────────

    public function writeCron(string $content): bool
    {
        return $this->send('cron.write', ['content' => $content])['success'] ?? false;
    }

    public function readCron(): string
    {
        return $this->send('cron.read', [])['output'] ?? '';
    }

    // ─── Email management ─────────────────────────────────────────────────────

    public function createEmailAccount(string $domain, string $username, string $email, string $passwordHash, int $quotaMb = 0): bool
    {
        return $this->send('email.create', compact('domain', 'username', 'email') + [
            'password_hash' => $passwordHash,
            'quota_mb' => (string) $quotaMb,
        ])['success'] ?? false;
    }

    public function deleteEmailAccount(string $domain, string $username, string $email): bool
    {
        return $this->send('email.delete', compact('domain', 'username', 'email'))['success'] ?? false;
    }

    public function updateEmailPassword(string $email, string $passwordHash): bool
    {
        return $this->send('email.update-password', ['email' => $email, 'password_hash' => $passwordHash])['success'] ?? false;
    }

    public function updateEmailQuota(string $email, int $quotaMb): bool
    {
        return $this->send('email.update-quota', ['email' => $email, 'quota_mb' => (string) $quotaMb])['success'] ?? false;
    }

    public function createEmailForwarder(string $source, string $destination): bool
    {
        return $this->send('email.forwarder-create', compact('source', 'destination'))['success'] ?? false;
    }

    public function deleteEmailForwarder(string $source): bool
    {
        return $this->send('email.forwarder-delete', ['source' => $source])['success'] ?? false;
    }

    public function createEmailAlias(string $alias, string $target): bool
    {
        return $this->send('email.alias-create', compact('alias', 'target'))['success'] ?? false;
    }

    public function deleteEmailAlias(string $alias): bool
    {
        return $this->send('email.alias-delete', ['alias' => $alias])['success'] ?? false;
    }

    /**
     * Setup DKIM. Returns ['private_key' => ..., 'public_key' => ...] or empty array on failure.
     */
    /** @return array<string, mixed> */
    public function setupDKIM(string $domain, string $selector): array
    {
        $result = $this->send('email.dkim-setup', compact('domain', 'selector'));
        if (! ($result['success'] ?? false)) {
            return [];
        }
        $decoded = json_decode($result['output'] ?? '', true);

        return is_array($decoded) ? $decoded : [];
    }

    public function updateAutoresponder(
        string $domain, string $username, bool $enabled,
        string $subject = '', string $message = '',
        string $startDate = '', string $endDate = ''
    ): bool {
        return $this->send('email.autoresponder-update', [
            'domain' => $domain, 'username' => $username,
            'enabled' => $enabled ? 'true' : 'false',
            'subject' => $subject, 'message' => $message,
            'start_date' => $startDate, 'end_date' => $endDate,
        ])['success'] ?? false;
    }

    public function setupMailboxAcl(): bool
    {
        return $this->send('email.acl-setup')['success'] ?? false;
    }

    public function setMailboxAcl(string $owner, string $delegate, string $access): bool
    {
        return $this->send('email.acl-set', compact('owner', 'delegate', 'access'))['success'] ?? false;
    }

    public function deleteMailboxAcl(string $owner, string $delegate): bool
    {
        return $this->send('email.acl-delete', compact('owner', 'delegate'))['success'] ?? false;
    }

    public function setMasterPassword(string $email, string $passwordHash): bool
    {
        return $this->send('email.master-password-set', [
            'email' => $email, 'password_hash' => $passwordHash,
        ])['success'] ?? false;
    }

    public function installRoundcube(
        string $domain, string $siteRoot, string $dbName,
        string $dbUser, string $dbPass, string $php
    ): bool {
        return $this->send('email.roundcube-install', [
            'domain' => $domain, 'site_root' => $siteRoot,
            'db_name' => $dbName, 'db_user' => $dbUser, 'db_pass' => $dbPass,
            'php' => $php,
        ])['success'] ?? false;
    }

    public function setupDav(?string $domain = null): bool
    {
        $params = $domain ? ['domain' => $domain] : [];

        return $this->send('email.dav-setup', $params)['success'] ?? false;
    }

    /** @param list<string> $usernames */
    public function provisionDav(string $domain, array $usernames): bool
    {
        return $this->send('email.dav-provision', [
            'domain' => $domain,
            'users' => implode(',', $usernames),
        ])['success'] ?? false;
    }

    public function setupMailTls(string $domain): bool
    {
        return $this->send('email.mail-tls-setup', ['domain' => $domain])['success'] ?? false;
    }

    public function setMailProtocols(bool $imap, bool $pop3, bool $smtp): bool
    {
        return $this->send('email.protocol-set', [
            'imap' => $imap ? 'true' : 'false',
            'pop3' => $pop3 ? 'true' : 'false',
            'smtp' => $smtp ? 'true' : 'false',
        ])['success'] ?? false;
    }

    // ─── Fail2ban management ──────────────────────────────────────────────────

    public function fail2banBan(string $ip, string $jail = 'sshd'): bool
    {
        return $this->send('fail2ban.ban', ['ip' => $ip, 'jail' => $jail])['success'] ?? false;
    }

    public function fail2banUnban(string $ip, string $jail = ''): bool
    {
        return $this->send('fail2ban.unban', ['ip' => $ip, 'jail' => $jail])['success'] ?? false;
    }

    public function fail2banWhitelist(string $ip): bool
    {
        return $this->send('fail2ban.whitelist', ['ip' => $ip])['success'] ?? false;
    }

    /** @return array<string, mixed> */
    public function supervisorCtl(string $action, string $process = ''): array
    {
        return $this->send('server.supervisorctl', compact('action', 'process'));
    }

    /** @return array<string, mixed> */
    public function setSupervisorAutoRestart(string $username, string $script, bool $autoRestart): array
    {
        return $this->send('site.supervisor-auto-restart', [
            'username' => $username,
            'script' => $script,
            'auto_restart' => $autoRestart ? 'true' : 'false',
        ]);
    }

    /**
     * Get the SHA-256 checksum of a backup file from the daemon.
     */
    /** @return array<string, mixed> */
    public function checkBackupChecksum(string $filepath): array
    {
        return $this->send('backup.checksum', ['filepath' => $filepath]);
    }

    /**
     * Redact sensitive fields (passwords, tokens) from logged daemon responses.
     */
    private function redactSensitive(string $text): string
    {
        $text = (string) preg_replace('/"password"\s*:\s*"[^"]*"/', '"password":"***REDACTED***"', $text);
        $text = (string) preg_replace('/"db_pass"\s*:\s*"[^"]*"/', '"db_pass":"***REDACTED***"', $text);
        $text = (string) preg_replace('/"db_root"\s*:\s*"[^"]*"/', '"db_root":"***REDACTED***"', $text);

        return $text;
    }

    public function applyPanelDomainRestrict(?string $domain): bool
    {
        try {
            $result = $this->send('panel_domain_restrict', ['domain' => $domain]);

            return (bool) ($result['ok'] ?? true);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
