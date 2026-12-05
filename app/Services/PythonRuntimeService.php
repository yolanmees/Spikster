<?php

namespace App\Services;

use App\Models\Site;
use InvalidArgumentException;
use RuntimeException;

/**
 * Starts and stops a Python app for a hosted site.
 *
 * The script name and port are checked here and again in the daemon. The
 * daemon builds a fixed shell command with an allowlisted action, so panel
 * input never reaches a shell as free text.
 */
class PythonRuntimeService
{
    public const ACTIONS = ['start', 'stop'];

    public function __construct(protected DaemonService $daemon) {}

    public function isValidScript(string $script): bool
    {
        if ($script === '' || strlen($script) > 120 || str_contains($script, '..')) {
            return false;
        }

        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]*$/', $script);
    }

    public function isValidPort(int $port): bool
    {
        return $port > 1024 && $port < 65535;
    }

    /**
     * @return array{success: bool, output: string}
     */
    public function run(Site $site, string $action, string $script = '', ?int $port = null): array
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException('Invalid Python action');
        }

        if ($site->isPanel()) {
            throw new RuntimeException('Cannot run a Python app for the panel site');
        }

        $script = $site->python_script ?? $script;
        if ($action === 'start' && ! $this->isValidScript($script)) {
            throw new InvalidArgumentException('Invalid Python script name');
        }

        $appPort = $port ?? $site->python_port ?? 8000;
        if (! $this->isValidPort($appPort)) {
            throw new InvalidArgumentException('Invalid Python port');
        }

        try {
            $result = $this->daemon->runPythonApp($site->username, $action, $script, $appPort);
        } catch (\Throwable $e) {
            return ['success' => false, 'output' => 'Cannot reach the daemon.'];
        }

        $success = (bool) ($result['success'] ?? false);
        $output = trim((string) ($result['output'] ?? ''));

        if (! $success) {
            return ['success' => false, 'output' => $output];
        }

        $site->update([
            'python_script' => $action === 'start' ? $script : $site->python_script,
            'python_port' => $action === 'start' ? $appPort : $site->python_port,
            'python_status' => $action === 'start',
        ]);
        AuditService::log('update', $site, 'Python app '.$action.'ed for '.$site->domain);

        return ['success' => true, 'output' => $output];
    }
}
