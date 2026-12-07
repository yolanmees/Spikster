<?php

namespace Tests\Unit;

use App\Services\AlertingService;
use App\Services\AlertThresholdService;
use App\Services\FailoverWatchService;
use App\Services\WebhookService;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AlertingServiceReplicaTest extends TestCase
{
    private function service(array $replica, WebhookService $webhooks, ?Cache $cache = null): AlertingService
    {
        $watch = $this->createMock(FailoverWatchService::class);
        $watch->method('replicaHealth')->willReturn([
            'replica' => array_merge([
                'state' => 'healthy',
                'healthy' => true,
                'lag_seconds' => 0,
                'last_error' => '',
                'reason' => 'Replica is running.',
            ], $replica),
            'checked_at' => '2026-12-07T12:00:00+00:00',
        ]);

        return new AlertingService(
            $webhooks,
            app(AlertThresholdService::class),
            $watch,
            $cache ?? app(Cache::class)
        );
    }

    public function test_down_replica_sends_a_critical_webhook_alert(): void
    {
        $webhooks = $this->createMock(WebhookService::class);
        $webhooks->expects($this->once())->method('dispatch')
            ->with('replica.alert', $this->callback(fn (array $payload): bool => $payload['severity'] === 'critical'
                && $payload['state'] === 'down'
                && $payload['replica']['last_error'] === 'Connection refused'));

        $result = $this->service([
            'state' => 'down',
            'healthy' => false,
            'last_error' => 'Connection refused',
            'reason' => 'Connection refused',
        ], $webhooks)->checkReplicaAndAlert(Carbon::parse('2026-12-07 12:00:00'));

        $this->assertSame('critical', $result['status']);
        $this->assertTrue($result['alerts_sent']);
        $this->assertSame('Replica is down: Connection refused', $result['issues'][0]['message']);
    }

    public function test_lagging_replica_sends_a_warning_webhook_alert(): void
    {
        $webhooks = $this->createMock(WebhookService::class);
        $webhooks->expects($this->once())->method('dispatch')
            ->with('replica.alert', $this->callback(fn (array $payload): bool => $payload['severity'] === 'warning'
                && $payload['state'] === 'lagging'));

        $result = $this->service([
            'state' => 'lagging',
            'healthy' => true,
            'lag_seconds' => 75,
            'reason' => 'Replica is running but behind the source.',
        ], $webhooks)->checkReplicaAndAlert(Carbon::parse('2026-12-07 12:00:00'));

        $this->assertSame('warning', $result['status']);
        $this->assertTrue($result['alerts_sent']);
        $this->assertSame('Replica is lagging by 75 seconds.', $result['issues'][0]['message']);
    }

    public function test_healthy_replica_does_not_send_an_alert(): void
    {
        $webhooks = $this->createMock(WebhookService::class);
        $webhooks->expects($this->never())->method('dispatch');

        $result = $this->service([], $webhooks)->checkReplicaAndAlert(Carbon::parse('2026-12-07 12:00:00'));

        $this->assertSame('healthy', $result['status']);
        $this->assertFalse($result['alerts_sent']);
        $this->assertSame([], $result['issues']);
    }

    public function test_repeated_problem_within_cooldown_is_not_sent_twice(): void
    {
        $cache = app(Cache::class);
        $webhooks = $this->createMock(WebhookService::class);
        $webhooks->expects($this->once())->method('dispatch');
        $service = $this->service([
            'state' => 'down',
            'healthy' => false,
            'reason' => 'Replica threads are not running.',
        ], $webhooks, $cache);

        $first = $service->checkReplicaAndAlert(Carbon::parse('2026-12-07 12:00:00'));
        $second = $service->checkReplicaAndAlert(Carbon::parse('2026-12-07 12:05:00'));

        $this->assertTrue($first['alerts_sent']);
        $this->assertFalse($second['alerts_sent']);
        $this->assertSame('critical', $second['status']);
    }

    public function test_a_new_state_sends_an_alert_within_cooldown(): void
    {
        $cache = app(Cache::class);
        $webhooks = $this->createMock(WebhookService::class);
        $webhooks->expects($this->exactly(2))->method('dispatch');
        $watch = $this->createMock(FailoverWatchService::class);
        $watch->method('replicaHealth')->willReturn([
            'replica' => [
                'state' => 'down',
                'healthy' => false,
                'lag_seconds' => null,
                'last_error' => '',
                'reason' => 'Replica threads are not running.',
            ],
            'checked_at' => '2026-12-07T12:00:00+00:00',
        ]);
        $service = new AlertingService(
            $webhooks,
            app(AlertThresholdService::class),
            $watch,
            $cache
        );

        $service->checkReplicaAndAlert(Carbon::parse('2026-12-07 12:00:00'));
        $watch = $this->createMock(FailoverWatchService::class);
        $watch->method('replicaHealth')->willReturn([
            'replica' => [
                'state' => 'lagging',
                'healthy' => true,
                'lag_seconds' => 75,
                'last_error' => '',
                'reason' => 'Replica is running but behind the source.',
            ],
            'checked_at' => '2026-12-07T12:05:00+00:00',
        ]);
        $changed = new AlertingService(
            $webhooks,
            app(AlertThresholdService::class),
            $watch,
            $cache
        );

        $result = $changed->checkReplicaAndAlert(Carbon::parse('2026-12-07 12:05:00'));

        $this->assertTrue($result['alerts_sent']);
        $this->assertSame('lagging', $result['state']);
    }
}
