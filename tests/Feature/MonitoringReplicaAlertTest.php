<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\FailoverWatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MonitoringReplicaAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitor_command_sends_replica_alert_only_to_listening_webhooks(): void
    {
        Http::fake(['example.com/*' => Http::response('ok', 200)]);

        $user = User::factory()->create();
        $listening = Webhook::create([
            'user_id' => $user->id,
            'name' => 'Replica alerts',
            'url' => 'https://example.com/replica',
            'events' => ['replica.alert'],
            'is_active' => true,
        ]);
        Webhook::create([
            'user_id' => $user->id,
            'name' => 'Metric alerts',
            'url' => 'https://example.com/metrics',
            'events' => ['monitoring.alert'],
            'is_active' => true,
        ]);

        $watch = $this->createMock(FailoverWatchService::class);
        $watch->method('replicaHealth')->willReturn([
            'replica' => [
                'state' => 'down',
                'healthy' => false,
                'lag_seconds' => null,
                'last_error' => 'Connection refused',
                'reason' => 'Connection refused',
            ],
            'checked_at' => '2026-12-07T12:00:00+00:00',
        ]);
        $this->app->instance(FailoverWatchService::class, $watch);

        Artisan::call('spikster:monitor-check', ['--alert' => true]);

        $this->assertSame(1, WebhookDelivery::count());
        $delivery = WebhookDelivery::firstOrFail();
        $this->assertSame($listening->id, $delivery->webhook_id);
        $this->assertSame('replica.alert', $delivery->event);
        $this->assertSame('success', $delivery->status);
        $this->assertSame('down', $delivery->payload['state']);
        $this->assertStringContainsString('Replica alert sent (critical)', Artisan::output());
    }

    public function test_single_server_check_skips_the_replica_alert(): void
    {
        Http::fake();

        $watch = $this->createMock(FailoverWatchService::class);
        $watch->expects($this->never())->method('replicaHealth');
        $this->app->instance(FailoverWatchService::class, $watch);

        Artisan::call('spikster:monitor-check', ['--server' => '1', '--alert' => true]);

        $this->assertSame(0, WebhookDelivery::count());
        $this->assertStringNotContainsString('Replica alert sent', Artisan::output());
    }

    public function test_healthy_replica_keeps_the_command_quiet(): void
    {
        Http::fake();

        $watch = $this->createMock(FailoverWatchService::class);
        $watch->method('replicaHealth')->willReturn([
            'replica' => [
                'state' => 'healthy',
                'healthy' => true,
                'lag_seconds' => 0,
                'last_error' => '',
                'reason' => 'Replica is running.',
            ],
            'checked_at' => '2026-12-07T12:00:00+00:00',
        ]);
        $this->app->instance(FailoverWatchService::class, $watch);

        Artisan::call('spikster:monitor-check', ['--alert' => true]);

        $this->assertSame(0, WebhookDelivery::count());
        $this->assertStringNotContainsString('Replica alert sent', Artisan::output());
    }
}
