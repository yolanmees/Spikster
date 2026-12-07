<?php

namespace App\Services;

use App\Models\Site;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Runs a fixed Composer action in the root of a hosted site.
 *
 * The action is picked from a small allowlist. The daemon builds the shell
 * command, so the panel never sends user input into a shell.
 */
class ComposerService
{
    public const ACTIONS = ['install', 'update'];

    public function __construct(protected DaemonService $daemon) {}

    /**
     * @return array{success: bool, output: string}
     */
    public function run(Site $site, string $action): array
    {
        if ($site->isPanel()) {
            throw new RuntimeException('Cannot run Composer for the panel site');
        }

        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException('Invalid Composer action');
        }

        try {
            $result = $this->daemon->runComposer($site->username, $action);
        } catch (\Throwable $e) {
            Log::error('ComposerService: daemon call failed', [
                'site_id' => $site->site_id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'output' => 'Cannot reach the daemon.'];
        }

        $success = (bool) ($result['success'] ?? false);
        $output = trim((string) ($result['output'] ?? ''));

        if (! $success) {
            return ['success' => false, 'output' => $output];
        }

        AuditService::log('update', $site, 'Composer '.$action.' run for '.$site->domain);

        return ['success' => true, 'output' => $output];
    }
}
