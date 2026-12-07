<?php

namespace Tests\Unit;

use App\Services\FailoverWatchService;
use App\Services\ReplicationStatusService;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FailoverWatchServiceTest extends TestCase
{
    private function service(array $status, ?Cache $cache = null): FailoverWatchService
    {
        $replication = $this->createMock(ReplicationStatusService::class);
        $replication->method('status')->willReturn(array_merge([
            'available' => true,
            'configured' => true,
            'healthy' => true,
            'io_running' => 'Yes',
            'sql_running' => 'Yes',
            'seconds_behind' => 0,
            'last_error' => '',
            'source_host' => 'db-primary.example.test',
        ], $status));

        return new FailoverWatchService($replication, $cache ?? app(Cache::class));
    }

    public function test_healthy_replica_is_reported_as_healthy(): void
    {
        $result = $this->service([])->replicaHealth();

        $this->assertSame('healthy', $result['replica']['state']);
        $this->assertTrue($result['replica']['healthy']);
        $this->assertSame(0, $result['replica']['lag_seconds']);
        $this->assertSame('Replica is running.', $result['replica']['reason']);
    }

    public function test_large_lag_is_reported_as_lagging(): void
    {
        config()->set('spikster.failover.replica_lag_warning_seconds', 30);

        $result = $this->service(['seconds_behind' => 75])->replicaHealth();

        $this->assertSame('lagging', $result['replica']['state']);
        $this->assertTrue($result['replica']['healthy']);
        $this->assertSame(75, $result['replica']['lag_seconds']);
    }

    public function test_stopped_threads_are_reported_as_down(): void
    {
        $result = $this->service([
            'healthy' => false,
            'io_running' => 'No',
            'sql_running' => 'No',
            'last_error' => 'Connection refused',
        ])->replicaHealth();

        $this->assertSame('down', $result['replica']['state']);
        $this->assertFalse($result['replica']['healthy']);
        $this->assertSame('Connection refused', $result['replica']['reason']);
    }

    public function test_missing_replica_after_a_previous_check_is_reported_as_down(): void
    {
        $cache = app(Cache::class);
        $cache->put(FailoverWatchService::CACHE_PREFIX.FailoverWatchService::SCOPE_REPLICA, [
            'state' => 'healthy',
            'seen_at' => Carbon::parse('2026-12-07 10:00:00')->toIso8601String(),
        ], now()->addDay());

        $service = $this->service([
            'available' => true,
            'configured' => false,
        ], $cache);

        $result = $service->replicaHealth(Carbon::parse('2026-12-07 12:00:00'));

        $this->assertSame('down', $result['replica']['state']);
        $this->assertFalse($result['replica']['healthy']);
    }

    public function test_unavailable_database_is_reported_as_unknown(): void
    {
        $result = $this->service([
            'available' => false,
            'seconds_behind' => null,
        ])->replicaHealth();

        $this->assertSame('unknown', $result['replica']['state']);
        $this->assertFalse($result['replica']['healthy']);
        $this->assertNull($result['replica']['lag_seconds']);
    }

    public function test_drift_is_detected_after_settings_change(): void
    {
        $service = $this->service([]);
        $scope = 'site:'.$this->randomScope();

        $service->capture($scope, ['php' => '8.4', 'domain' => 'old.example.test']);
        $this->assertFalse($service->detectDrift($scope, ['php' => '8.4', 'domain' => 'old.example.test'])['changed']);

        $drift = $service->detectDrift($scope, ['php' => '8.3', 'domain' => 'new.example.test']);

        $this->assertTrue($drift['baseline_found']);
        $this->assertTrue($drift['changed']);
        $this->assertCount(2, $drift['changes']);
        $this->assertSame(['field' => 'domain', 'before' => 'old.example.test', 'after' => 'new.example.test'], $drift['changes'][0]);
        $this->assertSame(['field' => 'php', 'before' => '8.4', 'after' => '8.3'], $drift['changes'][1]);
    }

    public function test_drift_without_baseline_reports_no_baseline(): void
    {
        $drift = $this->service([])->detectDrift('site:'.$this->randomScope(), ['php' => '8.4']);

        $this->assertFalse($drift['baseline_found']);
        $this->assertFalse($drift['changed']);
        $this->assertSame([], $drift['changes']);
    }

    public function test_capture_ignores_non_scalar_values(): void
    {
        $service = $this->service([]);
        $scope = 'site:'.$this->randomScope();

        $result = $service->capture($scope, ['php' => '8.4', 'nested' => ['a' => 1]]);

        $this->assertSame(['php' => '8.4'], $result['fields']);
    }

    private function randomScope(): string
    {
        return bin2hex(random_bytes(8));
    }
}
