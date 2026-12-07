<?php

namespace App\Services;

use App\Models\Site;
use InvalidArgumentException;
use RuntimeException;

/**
 * Starts and stops queue workers for a hosted site.
 *
 * The queue name and process count are checked here and again in the daemon.
 * The daemon writes a fixed supervisor program, so panel input never reaches
 * a config file or a shell as free text.
 */
class QueueWorkerService
{
    public const ACTIONS = ['start', 'stop'];

    public function __construct(protected DaemonService $daemon) {}

    public function isValidQueue(string $queue): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]{1,60}$/', $queue);
    }

    public function isValidProcesses(int $processes): bool
    {
        return $processes >= 1 && $processes <= 16;
    }

    /**
     * @return array{success: bool, output: string}
     */
    public function run(Site $site, string $action, string $queue = '', ?int $processes = null): array
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException('Invalid queue worker action');
        }

        if ($site->isPanel()) {
            throw new RuntimeException('Cannot run a queue worker for the panel site');
        }

        $name = $site->queue_name ?? $queue;
        if ($action === 'start' && ! $this->isValidQueue($name)) {
            throw new InvalidArgumentException('Invalid queue name');
        }

        $count = $processes ?? $site->queue_processes ?? 1;
        if (! $this->isValidProcesses($count)) {
            throw new InvalidArgumentException('Invalid process count');
        }

        try {
            $result = $this->daemon->runQueueWorker($site->username, $action, $name, $count);
        } catch (\Throwable $e) {
            return ['success' => false, 'output' => 'Cannot reach the daemon.'];
        }

        $success = (bool) ($result['success'] ?? false);
        $output = trim((string) ($result['output'] ?? ''));

        if (! $success) {
            return ['success' => false, 'output' => $output];
        }

        $site->update([
            'queue_name' => $action === 'start' ? $name : $site->queue_name,
            'queue_processes' => $action === 'start' ? $count : $site->queue_processes,
            'queue_status' => $action === 'start',
        ]);
        AuditService::log('update', $site, 'Queue worker '.$action.'ed for '.$site->domain);

        return ['success' => true, 'output' => $output];
    }
}
