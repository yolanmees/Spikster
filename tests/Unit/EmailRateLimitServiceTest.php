<?php

namespace Tests\Unit;

use App\Models\EmailRateLimit;
use App\Models\EmailRateLimitEvent;
use App\Models\Site;
use App\Services\EmailRateLimitService;
use App\Services\EmailSendBlockService;
use App\Services\WebhookService;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Tests\TestCase;

class EmailRateLimitServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Log::spy();
    }

    public function test_save_normalizes_a_mailbox_and_updates_the_same_rule(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailRateLimitService::class);

        $rule = $service->save($site, [
            'scope' => 'mailbox',
            'target' => '  Owner@Example.Test ',
            'hourly_limit' => 10,
            'daily_limit' => 100,
            'warn_percent' => 70,
        ]);

        $this->assertSame('owner@example.test', $rule->target);
        $this->assertTrue($rule->enabled);

        $updated = $service->save($site, [
            'scope' => 'mailbox',
            'target' => 'owner@example.test',
            'hourly_limit' => 20,
            'daily_limit' => 200,
            'warn_percent' => 80,
        ]);

        $this->assertSame($rule->id, $updated->id);
        $this->assertSame(20, $updated->hourly_limit);
        $this->assertSame(1, EmailRateLimit::count());
    }

    public function test_targets_from_another_domain_are_rejected(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailRateLimitService::class);

        try {
            $service->save($site, ['scope' => 'mailbox', 'target' => 'owner@other.test', 'hourly_limit' => 10]);
            $this->fail('A foreign mailbox should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('belong to this site', $exception->getMessage());
        }

        try {
            $service->save($site, ['scope' => 'domain', 'target' => 'other.test', 'daily_limit' => 10]);
            $this->fail('A foreign domain should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('from this site', $exception->getMessage());
        }

        $this->assertSame(0, $service->rulesForSite($site)->count());
    }

    public function test_a_rule_needs_at_least_one_limit(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Set an hourly or a daily limit.');

        app(EmailRateLimitService::class)->save($site, [
            'scope' => 'domain',
            'target' => 'example.test',
        ]);
    }

    public function test_domain_limits_apply_to_every_mailbox_of_the_site(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailRateLimitService::class);
        $service->save($site, ['scope' => 'domain', 'target' => 'example.test', 'hourly_limit' => 2, 'daily_limit' => 10]);

        $this->assertTrue($service->registerSend($site, 'one@example.test')['allowed']);
        $this->assertTrue($service->registerSend($site, 'two@example.test')['allowed']);
        $decision = $service->registerSend($site, 'three@example.test');

        $this->assertFalse($decision['allowed']);
        $this->assertSame(2, EmailRateLimitEvent::count());
        $this->assertSame(2, $decision['rules'][0]['hour']['sent']);
    }

    public function test_a_mailbox_rule_is_stricter_than_the_domain_rule(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailRateLimitService::class);
        $service->save($site, ['scope' => 'domain', 'target' => 'example.test', 'hourly_limit' => 10, 'daily_limit' => 50]);
        $service->save($site, ['scope' => 'mailbox', 'target' => 'boss@example.test', 'hourly_limit' => 1, 'daily_limit' => 5]);

        $this->assertTrue($service->registerSend($site, 'boss@example.test')['allowed']);
        $this->assertFalse($service->preview($site, 'boss@example.test')['allowed']);
        $this->assertTrue($service->preview($site, 'other@example.test')['allowed']);
    }

    public function test_a_warning_is_sent_once_for_one_window(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $webhooks = $this->createMock(WebhookService::class);
        $webhooks->expects($this->once())->method('dispatch')
            ->with('email.rate-limit', $this->callback(fn (array $payload): bool => $payload['level'] === 'warning'
                && $payload['sent'] === 2
                && $payload['target'] === 'owner@example.test'));
        $this->app->instance(WebhookService::class, $webhooks);

        $service = app(EmailRateLimitService::class);
        $service->save($site, [
            'scope' => 'mailbox',
            'target' => 'owner@example.test',
            'hourly_limit' => 4,
            'daily_limit' => null,
            'warn_percent' => 50,
        ]);

        $this->assertFalse($service->registerSend($site, 'owner@example.test')['warning']);
        $this->assertTrue($service->registerSend($site, 'owner@example.test')['warning']);
        $this->assertTrue($service->registerSend($site, 'owner@example.test')['warning']);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_blocked_send_is_not_counted_and_alerts_once(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $webhooks = $this->createMock(WebhookService::class);
        $webhooks->expects($this->once())->method('dispatch')
            ->with('email.rate-limit', $this->callback(fn (array $payload): bool => $payload['level'] === 'limit'));
        $this->app->instance(WebhookService::class, $webhooks);

        $service = app(EmailRateLimitService::class);
        $service->save($site, ['scope' => 'mailbox', 'target' => 'owner@example.test', 'hourly_limit' => 1, 'daily_limit' => 10]);

        $this->assertTrue($service->registerSend($site, 'owner@example.test')['allowed']);
        $this->assertFalse($service->registerSend($site, 'owner@example.test')['allowed']);
        $this->assertFalse($service->registerSend($site, 'owner@example.test')['allowed']);
        $this->assertSame(1, EmailRateLimitEvent::count());
    }

    public function test_disabled_rules_do_not_block_and_can_be_removed(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailRateLimitService::class);
        $rule = $service->save($site, [
            'scope' => 'domain',
            'target' => 'example.test',
            'hourly_limit' => 1,
            'daily_limit' => 5,
            'enabled' => false,
        ]);

        $this->assertTrue($service->preview($site, 'owner@example.test')['allowed']);
        $this->assertCount(1, $service->statusForSite($site));
        $this->assertTrue($service->remove($site, $rule->id));
        $this->assertCount(0, $service->statusForSite($site));
        $this->assertSame(0, EmailRateLimitEvent::count());
    }

    public function test_a_blocked_mailbox_cannot_send_even_without_a_rate_limit(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        app(EmailSendBlockService::class)->block($site, [
            'email' => 'owner@example.test',
            'minutes' => 30,
        ]);

        $service = app(EmailRateLimitService::class);
        $preview = $service->preview($site, 'owner@example.test');

        $this->assertTrue($preview['blocked']);
        $this->assertFalse($preview['allowed']);
        $this->assertSame('Sending is blocked for this mailbox.', $preview['message']);

        $decision = $service->registerSend($site, 'owner@example.test');

        $this->assertFalse($decision['allowed']);
        $this->assertSame(0, EmailRateLimitEvent::count());
    }
}
