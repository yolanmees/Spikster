<?php

namespace App\Services;

use App\Models\Server;
use App\Models\ServerMetric;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class AlertingService
{
    public const REPLICA_ALERT_CACHE_KEY = 'spikster.alerting.replica';

    public const REPLICA_STATE_DOWN = 'down';

    public const REPLICA_STATE_LAGGING = 'lagging';

    public function __construct(
        protected WebhookService $webhookService,
        protected AlertThresholdService $alertThresholdService,
        protected FailoverWatchService $watch,
        protected Cache $cache
    ) {}

    /**
     * @return array{status: string, alerts_sent: bool, issues: array<int, array{type: string, severity: string, value: int|float, message: string}>}
     */
    public function checkAndAlert(Server $server): array
    {
        $issues = [];
        $metric = ServerMetric::getLatestForServer($server->id);

        if (! $metric) {
            return ['status' => 'unknown', 'alerts_sent' => false, 'issues' => []];
        }

        $thresholds = $this->alertThresholdService->thresholds();
        $alerts = [];

        if ($this->thresholdExceeded((float) $metric->cpu_percent, $thresholds['cpu']['critical'] ?? 90)) {
            $alerts[] = ['type' => 'cpu', 'severity' => 'critical', 'value' => (int) $metric->cpu_percent, 'message' => "CPU usage critical: {$metric->cpu_percent}%"];
        } elseif ($this->thresholdExceeded((float) $metric->cpu_percent, $thresholds['cpu']['warning'] ?? 70)) {
            $alerts[] = ['type' => 'cpu', 'severity' => 'warning', 'value' => (int) $metric->cpu_percent, 'message' => "CPU usage high: {$metric->cpu_percent}%"];
        }

        if ($this->thresholdExceeded((float) $metric->memory_percent, $thresholds['memory']['critical'] ?? 95)) {
            $alerts[] = ['type' => 'memory', 'severity' => 'critical', 'value' => (int) $metric->memory_percent, 'message' => "Memory usage critical: {$metric->memory_percent}%"];
        } elseif ($this->thresholdExceeded((float) $metric->memory_percent, $thresholds['memory']['warning'] ?? 80)) {
            $alerts[] = ['type' => 'memory', 'severity' => 'warning', 'value' => (int) $metric->memory_percent, 'message' => "Memory usage high: {$metric->memory_percent}%"];
        }

        if ($this->thresholdExceeded((float) $metric->disk_percent, $thresholds['disk']['critical'] ?? 90)) {
            $alerts[] = ['type' => 'disk', 'severity' => 'critical', 'value' => (int) $metric->disk_percent, 'message' => "Disk usage critical: {$metric->disk_percent}%"];
        } elseif ($this->thresholdExceeded((float) $metric->disk_percent, $thresholds['disk']['warning'] ?? 80)) {
            $alerts[] = ['type' => 'disk', 'severity' => 'warning', 'value' => (int) $metric->disk_percent, 'message' => "Disk usage high: {$metric->disk_percent}%"];
        }

        if (empty($alerts)) {
            return ['status' => 'healthy', 'alerts_sent' => false, 'issues' => []];
        }

        $this->sendAlerts($server, $alerts);

        return [
            'status' => collect($alerts)->contains(fn ($a) => $a['severity'] === 'critical') ? 'critical' : 'warning',
            'alerts_sent' => true,
            'issues' => $alerts,
        ];
    }

    /**
     * @return array<string, array{status: string, alerts_sent: bool, issues: array<int, array{type: string, severity: string, value: int|float, message: string}>}>
     */
    public function checkAllServers(): array
    {
        $results = [];
        foreach (Server::active()->get() as $server) {
            $results[$server->server_id] = $this->checkAndAlert($server);
        }

        return $results;
    }

    /**
     * Report replica problems through the normal webhook channel.
     *
     * This only reads replica health. It never switches a database over.
     *
     * @return array{status: string, alerts_sent: bool, issues: list<array<string, mixed>>, state: string, checked_at: string}
     */
    public function checkReplicaAndAlert(?CarbonInterface $now = null): array
    {
        $now = $now ?? Carbon::now();
        $health = $this->watch->replicaHealth($now);
        $replica = $health['replica'];
        $state = (string) $replica['state'];
        $checkedAt = $health['checked_at'];

        if (! in_array($state, [self::REPLICA_STATE_DOWN, self::REPLICA_STATE_LAGGING], true)) {
            $this->cache->forget(self::REPLICA_ALERT_CACHE_KEY);

            return [
                'status' => 'healthy',
                'alerts_sent' => false,
                'issues' => [],
                'state' => $state,
                'checked_at' => $checkedAt,
            ];
        }

        $severity = $state === self::REPLICA_STATE_DOWN ? 'critical' : 'warning';
        $reason = $replica['reason'];
        $lag = $replica['lag_seconds'] ?? null;
        $alert = [
            'type' => 'replica',
            'severity' => $severity,
            'state' => $state,
            'value' => $lag,
            'message' => $state === self::REPLICA_STATE_DOWN
                ? 'Replica is down: '.($reason !== '' ? $reason : 'Replica threads are not running.')
                : 'Replica is lagging by '.($lag ?? 0).' seconds.',
            'checked_at' => $checkedAt,
        ];

        if (! $this->shouldSendReplicaAlert($state, $now)) {
            return [
                'status' => $severity,
                'alerts_sent' => false,
                'issues' => [$alert],
                'state' => $state,
                'checked_at' => $checkedAt,
            ];
        }

        $this->webhookService->dispatch('replica.alert', [
            'severity' => $severity,
            'state' => $state,
            'replica' => $replica,
            'checked_at' => $checkedAt,
        ]);

        Log::warning("Database replica is {$state}", [
            'state' => $state,
            'reason' => $reason,
            'lag_seconds' => $lag,
        ]);

        $this->cache->put(self::REPLICA_ALERT_CACHE_KEY, [
            'state' => $state,
            'sent_at' => $now->toIso8601String(),
        ], now()->addDay());

        return [
            'status' => $severity,
            'alerts_sent' => true,
            'issues' => [$alert],
            'state' => $state,
            'checked_at' => $checkedAt,
        ];
    }

    private function shouldSendReplicaAlert(string $state, CarbonInterface $now): bool
    {
        $last = $this->cache->get(self::REPLICA_ALERT_CACHE_KEY);

        if (! is_array($last) || ! isset($last['state'], $last['sent_at'])) {
            return true;
        }

        if ($last['state'] !== $state) {
            return true;
        }

        try {
            $sentAt = Carbon::parse((string) $last['sent_at']);
        } catch (Throwable) {
            return true;
        }

        $cooldown = max(1, (int) config('spikster.failover.replica_alert_cooldown_minutes', 30));

        return $now->greaterThanOrEqualTo($sentAt->addMinutes($cooldown));
    }

    protected function thresholdExceeded(float $value, int $threshold): bool
    {
        return $value >= $threshold;
    }

    /**
     * @param  array<int, array{type: string, severity: string, value: int|float, message: string}>  $alerts
     */
    protected function sendAlerts(Server $server, array $alerts): void
    {
        $severity = collect($alerts)->contains(fn ($a) => $a['severity'] === 'critical') ? 'critical' : 'warning';

        $this->webhookService->dispatch('monitoring.alert', [
            'server_id' => $server->server_id,
            'server_name' => $server->name,
            'server_ip' => $server->ip,
            'severity' => $severity,
            'alerts' => $alerts,
            'checked_at' => now()->toIso8601String(),
        ]);

        Log::warning("Server {$server->name} ({$server->ip}) triggered {$severity} alert", [
            'server_id' => $server->server_id,
            'alerts' => $alerts,
        ]);
    }
}
