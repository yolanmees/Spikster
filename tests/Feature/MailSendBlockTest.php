<?php

namespace Tests\Feature;

use App\Models\EmailRateLimitEvent;
use App\Models\EmailSendBlock;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailSendBlockTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('send-block-test')->plainTextToken];
    }

    public function test_store_list_and_release_a_send_block(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->postJson("/api/sites/{$site->site_id}/email/send-blocks", [
            'email' => 'owner@example.test',
            'reason' => 'spam report',
            'minutes' => 60,
        ], $this->headers)->assertCreated()
            ->assertJsonPath('block.email', 'owner@example.test')
            ->assertJsonPath('block.reason', 'spam report');

        $this->getJson("/api/sites/{$site->site_id}/email/send-blocks", $this->headers)
            ->assertOk()
            ->assertJsonCount(1, 'blocks')
            ->assertJsonPath('blocks.0.active', true);

        $id = EmailSendBlock::firstOrFail()->id;
        $this->deleteJson("/api/sites/{$site->site_id}/email/send-blocks/{$id}", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(0, EmailSendBlock::count());
    }

    public function test_a_foreign_mailbox_is_rejected(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->postJson("/api/sites/{$site->site_id}/email/send-blocks", [
            'email' => 'owner@other.test',
            'minutes' => 60,
        ], $this->headers)->assertStatus(422);

        $this->assertSame(0, EmailSendBlock::count());
    }

    public function test_a_blocked_sender_is_refused_without_counting_a_send(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $this->postJson("/api/sites/{$site->site_id}/email/send-blocks", [
            'email' => 'owner@example.test',
            'minutes' => 60,
        ], $this->headers)->assertCreated();

        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits/check", [
            'sender' => 'owner@example.test',
        ], $this->headers)->assertOk()
            ->assertJsonPath('allowed', false)
            ->assertJsonPath('blocked', true)
            ->assertJsonPath('message', 'Sending is blocked for this mailbox.');

        $this->postJson("/api/sites/{$site->site_id}/email/rate-limits/register", [
            'sender' => 'owner@example.test',
        ], $this->headers)->assertStatus(429)
            ->assertJsonPath('allowed', false);

        $this->assertSame(0, EmailRateLimitEvent::count());
    }

    public function test_send_block_routes_require_authentication(): void
    {
        $site = Site::factory()->create();

        $this->getJson("/api/sites/{$site->site_id}/email/send-blocks")->assertUnauthorized();
        $this->postJson("/api/sites/{$site->site_id}/email/send-blocks", [
            'email' => 'owner@example.test',
        ])->assertUnauthorized();
    }
}
