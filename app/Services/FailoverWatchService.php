<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Watches replica health and checks site settings against a saved baseline.
 *
 * The service never changes server state. It reads the replica status and
 * stores a small snapshot in the cache so a panel reload can show what
 * changed since the last check.
 */
class FailoverWatchService
{
    public const CACHE_PREFIX = 'spikster.failover.';

    public const SCOPE_REPLICA = 'replica';

    public function __construct(
        protected ReplicationStatusService $replication,
        protected Cache $cache
    ) {}

    /**
     * @return array{replica: array{state: string, healthy: bool, lag_seconds: int|null, last_error: string, reason: string}, checked_at: string}
     */
    public function replicaHealth(?CarbonInterface $now = null): array
    {
        $now = $now ?? Carbon::now();

        try {
            $status = $this->replication->status();
        } catch (Throwable) {
            $status = [
                'available' => false,
                'configured' => false,
                'healthy' => false,
                'seconds_behind' => null,
                'last_error' => '',
            ];
        }

        $previous = $this->cache->get($this->key(self::SCOPE_REPLICA));

        $state = 'unknown';
        $reason = 'Replication status is not available on this database server.';

        if ($status['available']) {
            if (! $status['configured']) {
                [$state, $reason] = $this->missingReplicaState($previous, $now);
            } elseif ($status['healthy']) {
                $state = $this->replicaStateFromLag($status['seconds_behind']);
                $reason = $state === 'healthy'
                    ? 'Replica is running.'
                    : 'Replica is running but behind the source.';
            } else {
                $state = 'down';
                $reason = $status['last_error'] !== ''
                    ? $status['last_error']
                    : 'Replica threads are not running.';
            }
        }

        try {
            $this->cache->put($this->key(self::SCOPE_REPLICA), [
                'state' => $state,
                'seen_at' => $now->toIso8601String(),
            ], now()->addDays(7));
        } catch (Throwable) {
            // A failed cache write must not hide the status of this check.
        }

        return [
            'replica' => [
                'state' => $state,
                'healthy' => in_array($state, ['healthy', 'lagging'], true),
                'lag_seconds' => $status['seconds_behind'],
                'last_error' => $status['last_error'],
                'reason' => $reason,
            ],
            'checked_at' => $now->toIso8601String(),
        ];
    }

    /**
     * Capture the settings we can compare on the next watch run.
     *
     * @param  array<string, mixed>  $settings
     * @return array{saved: bool, fields: array<string, mixed>}
     */
    public function capture(string $scope, array $settings): array
    {
        $fields = $this->normalize($settings);
        $this->cache->put($this->key('baseline.'.$scope), [
            'fields' => $fields,
            'saved_at' => Carbon::now()->toIso8601String(),
        ], now()->addDays(30));

        return ['saved' => true, 'fields' => $fields];
    }

    /**
     * Compare current settings with the saved baseline.
     *
     * @param  array<string, mixed>  $settings
     * @return array{baseline_found: bool, changed: bool, changes: list<array{field: string, before: mixed, after: mixed}>, checked_at: string}
     */
    public function detectDrift(string $scope, array $settings): array
    {
        $current = $this->normalize($settings);
        $baseline = $this->cache->get($this->key('baseline.'.$scope));

        if (! is_array($baseline) || ! isset($baseline['fields']) || ! is_array($baseline['fields'])) {
            return [
                'baseline_found' => false,
                'changed' => false,
                'changes' => [],
                'checked_at' => Carbon::now()->toIso8601String(),
            ];
        }

        $changes = [];
        foreach ($current as $field => $value) {
            if (! array_key_exists($field, $baseline['fields'])) {
                $changes[] = ['field' => $field, 'before' => null, 'after' => $value];

                continue;
            }

            if ($baseline['fields'][$field] !== $value) {
                $changes[] = [
                    'field' => $field,
                    'before' => $baseline['fields'][$field],
                    'after' => $value,
                ];
            }
        }

        foreach ($baseline['fields'] as $field => $value) {
            if (! array_key_exists($field, $current)) {
                $changes[] = ['field' => $field, 'before' => $value, 'after' => null];
            }
        }

        return [
            'baseline_found' => true,
            'changed' => $changes !== [],
            'changes' => $changes,
            'checked_at' => Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function missingReplicaState(mixed $previous, CarbonInterface $now): array
    {
        $state = 'not-configured';
        $reason = 'No replica is configured on this database server.';

        if (is_array($previous) && isset($previous['seen_at'])) {
            $seenAt = Carbon::parse($previous['seen_at']);
            $state = 'down';
            $reason = 'The replica was seen before but is now missing.';
        }

        return [$state, $reason];
    }

    private function replicaStateFromLag(mixed $lag): string
    {
        if (! is_numeric($lag)) {
            return 'unknown';
        }

        $warning = (int) config('spikster.failover.replica_lag_warning_seconds', 60);

        return (int) $lag >= $warning ? 'lagging' : 'healthy';
    }

    /**
     * Keep only scalar values, sorted so the same input gives the same result.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, string|int|float|bool|null>
     */
    private function normalize(array $settings): array
    {
        $fields = [];

        foreach ($settings as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $fields[(string) $key] = $value;
            }
        }

        ksort($fields);

        return $fields;
    }

    private function key(string $name): string
    {
        return self::CACHE_PREFIX.$name;
    }
}
