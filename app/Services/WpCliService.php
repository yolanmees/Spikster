<?php

namespace App\Services;

use App\Models\Site;
use App\Models\Wordpress;
use Illuminate\Support\Facades\Log;
use Throwable;

class WpCliService
{
    private const ALLOWED_SUBCOMMANDS = [
        'plugin', 'theme', 'core', 'option', 'post', 'term', 'user',
        'cache', 'db', 'config', 'cron', 'rewrite', 'transient',
    ];

    private const READ_ONLY_ACTIONS = ['list', 'get', 'status', 'check-update'];

    public function __construct(private RemoteDaemonService $daemon) {}

    /** @return array{success: bool, output?: string, message?: string} */
    public function run(Site $site, Wordpress $wordpress, string $command): array
    {
        if ((string) $wordpress->site_id !== (string) $site->site_id) {
            return ['success' => false, 'message' => 'This WordPress install does not belong to the site.'];
        }

        $parts = preg_split('/\s+/', trim($command)) ?: [];
        if (count($parts) < 2 || ! in_array(strtolower($parts[0]), self::ALLOWED_SUBCOMMANDS, true)) {
            return ['success' => false, 'message' => 'This WP-CLI command is not allowed.'];
        }

        if (! in_array(strtolower($parts[1]), self::READ_ONLY_ACTIONS, true)) {
            return ['success' => false, 'message' => 'Only read commands are allowed here.'];
        }

        if (preg_match('/[;&|`$(){}\[\]<>#~*?"\'\\\\\n\r]/', $command)) {
            return ['success' => false, 'message' => 'This WP-CLI command has unsafe characters.'];
        }

        try {
            if (! $site->server) {
                return ['success' => false, 'message' => 'No server linked.'];
            }
            $result = $this->daemon->send($site->server, 'site.wp-cli', [
                'username' => (string) $site->username,
                'path' => (string) $wordpress->path,
                'command' => trim($command),
            ]);
        } catch (Throwable $e) {
            Log::error('WP-CLI request failed', ['site_id' => $site->getKey(), 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Could not run this command.'];
        }

        if (! ($result['success'] ?? false)) {
            return ['success' => false, 'message' => 'Could not run this command.'];
        }

        return ['success' => true, 'output' => (string) ($result['output'] ?? '')];
    }
}
