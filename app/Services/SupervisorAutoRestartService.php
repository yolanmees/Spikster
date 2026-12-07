<?php

namespace App\Services;

use App\Models\Site;

/**
 * Updates the autorestart value of a site supervisor program.
 *
 * The site command is checked before it is sent to the daemon. The daemon
 * validates it again before writing a config file.
 */
class SupervisorAutoRestartService
{
    public function __construct(protected DaemonService $daemon) {}

    public function isValidScript(string $script): bool
    {
        return $script !== ''
            && ! preg_match('/[;&|`$(){}\[\]!<>#~\n\r\\\\"\']|\\.\\.|^\//', $script);
    }

    /** @return array{success: bool, message: string} */
    public function set(Site $site, bool $autoRestart): array
    {
        $script = (string) ($site->supervisor ?? '');

        if (! $this->isValidScript($script)) {
            return ['success' => false, 'message' => 'Invalid supervisor command.'];
        }

        try {
            $result = $this->daemon->setSupervisorAutoRestart($site->username, $script, $autoRestart);
        } catch (\Throwable) {
            return ['success' => false, 'message' => 'Cannot reach the daemon.'];
        }

        if (! ($result['success'] ?? false)) {
            return ['success' => false, 'message' => 'Auto restart update failed.'];
        }

        $site->update(['supervisor_auto_restart' => $autoRestart]);
        AuditService::log('update', $site, 'Supervisor auto restart set to '.($autoRestart ? 'on' : 'off').' for '.$site->domain);

        return ['success' => true, 'message' => 'Auto restart '.($autoRestart ? 'enabled.' : 'disabled.')];
    }
}
