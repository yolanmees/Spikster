<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\MailBlockManager;
use App\Models\EmailSendBlock;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MailBlockManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_a_mailbox_can_be_blocked_and_released(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        Livewire::test(MailBlockManager::class, ['site' => $site])
            ->set('email', 'owner@example.test')
            ->set('minutes', 45)
            ->set('reason', 'spam report')
            ->call('block')
            ->assertSet('message', 'Mailbox blocked from sending.')
            ->assertSee('owner@example.test')
            ->assertSee('spam report')
            ->call('unblock', EmailSendBlock::firstOrFail()->id)
            ->assertSet('message', 'Mailbox released.')
            ->assertSee('No blocked mailboxes.');

        $this->assertSame(0, EmailSendBlock::count());
    }

    public function test_a_foreign_mailbox_shows_a_plain_error(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        Livewire::test(MailBlockManager::class, ['site' => $site])
            ->set('email', 'owner@other.test')
            ->set('minutes', 10)
            ->call('block')
            ->assertSet('error', 'The mailbox must belong to this site.')
            ->assertSet('message', '');

        $this->assertSame(0, EmailSendBlock::count());
    }

    public function test_blocking_is_denied_without_permission(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $this->actingAs(User::factory()->create());

        Livewire::test(MailBlockManager::class, ['site' => $site])
            ->set('email', 'owner@example.test')
            ->set('minutes', 10)
            ->call('block')
            ->assertForbidden();
    }
}
