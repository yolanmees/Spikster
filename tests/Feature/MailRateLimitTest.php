<?php

namespace Tests\Feature;

use App\Models\EmailRateLimit;
use App\Models\EmailRateLimitEvent;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('rate-limit-test')->plainTextToken];
    }

    public function test_store_list_and_delete_a_rate_limit(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits", [
            'scope' => 'mailbox',
            'target' => 'owner@example.test',
            'hourly_limit' => 10,
            'daily_limit' => 100,
        ], $this->headers)->assertCreated()->assertJsonPath('rule.target', 'owner@example.test');

        $this->getJson("/api/sites/{$site->site_id}/email/rate-limits", $this->headers)
            ->assertOk()
            ->assertJsonPath('rules.0.hour.limit', 10)
            ->assertJsonPath('rules.0.day.limit', 100)
            ->assertJsonCount(1, 'rules');

        $id = EmailRateLimit::firstOrFail()->id;
        $this->deleteJson("/api/sites/{$site->site_id}/email/rate-limits/{$id}", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(0, EmailRateLimit::count());
    }

    public function test_a_foreign_target_is_rejected(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits", [
            'scope' => 'mailbox',
            'target' => 'owner@other.test',
            'hourly_limit' => 10,
        ], $this->headers)->assertStatus(422);
    }

    public function test_check_does_not_count_and_register_counts_one_send(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits", [
            'scope' => 'domain',
            'target' => 'example.test',
            'hourly_limit' => 2,
            'daily_limit' => 10,
        ], $this->headers)->assertCreated();

        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits/check", [
            'sender' => 'owner@example.test',
        ], $this->headers)->assertOk()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('rules.0.hour.sent', 0);

        $this->assertSame(0, EmailRateLimitEvent::count());

        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits/register", [
            'sender' => 'owner@example.test',
        ], $this->headers)->assertOk()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('rules.0.hour.sent', 1);

        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits/register", [
            'sender' => 'owner@example.test',
        ], $this->headers)->assertOk()
            ->assertJsonPath('allowed', true);

        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits/register", [
            'sender' => 'owner@example.test',
        ], $this->headers)->assertStatus(429)
            ->assertJsonPath('allowed', false);

        $this->assertSame(2, EmailRateLimitEvent::count());
    }

    public function test_rate_limit_routes_require_authentication(): void
    {
        $site = Site::factory()->create();

        $this->getJson("/api/sites/{$site->site_id}/email/rate-limits")->assertUnauthorized();
        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits/register", ['sender' => 'owner@example.test'])
            ->assertUnauthorized();
    }
}
