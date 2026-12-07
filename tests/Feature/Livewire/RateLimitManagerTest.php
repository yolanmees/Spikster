<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\RateLimitManager;
use App\Models\EmailRateLimit;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RateLimitManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_a_limit_can_be_saved_and_seen(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        Livewire::test(RateLimitManager::class, ['site' => $site])
            ->set('scope', 'mailbox')
            ->set('target', 'owner@example.test')
            ->set('hourlyLimit', 10)
            ->set('dailyLimit', 100)
            ->set('warnPercent', 80)
            ->call('save')
            ->assertSet('message', 'Rate limit saved.')
            ->assertSet('error', '')
            ->assertSee('mailbox: owner@example.test');

        $this->assertDatabaseHas('email_rate_limits', [
            'site_id' => $site->id,
            'scope' => 'mailbox',
            'target' => 'owner@example.test',
            'hourly_limit' => 10,
        ]);
    }

    public function test_invalid_input_is_shown_to_the_user(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        Livewire::test(RateLimitManager::class, ['site' => $site])
            ->set('target', 'owner@other.test')
            ->call('save')
            ->assertSet('error', 'The mailbox must belong to this site.');

        Livewire::test(RateLimitManager::class, ['site' => $site])
            ->set('target', '')
            ->call('save')
            ->assertHasErrors('target');
    }

    public function test_a_limit_can_be_deleted(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        Livewire::test(RateLimitManager::class, ['site' => $site])
            ->set('scope', 'domain')
            ->set('target', 'example.test')
            ->set('hourlyLimit', 5)
            ->set('dailyLimit', 50)
            ->call('save')
            ->assertCount('rules', 1);

        $id = EmailRateLimit::firstOrFail()->id;

        Livewire::test(RateLimitManager::class, ['site' => $site])
            ->call('remove', $id)
            ->assertSet('message', 'Rate limit deleted.')
            ->assertSee('No rate limits yet.');
    }

    public function test_saving_requires_permission(): void
    {
        $site = Site::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(RateLimitManager::class, ['site' => $site])
            ->set('scope', 'domain')
            ->set('target', $site->domain)
            ->set('hourlyLimit', 5)
            ->call('save')
            ->assertForbidden();
    }
}
