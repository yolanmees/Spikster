<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\MailingListManager;
use App\Models\EmailMailingList;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use Tests\TestCase;

class MailingListManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_a_mailing_list_can_be_created_and_deleted(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        Livewire::test(MailingListManager::class, ['site' => $site])
            ->set('address', 'team@example.test')
            ->set('membersText', "one@example.com\ntwo@example.com")
            ->set('description', 'Team mail')
            ->call('create')
            ->assertSet('message', 'Mailing list created.')
            ->assertSee('team@example.test')
            ->call('delete', EmailMailingList::firstOrFail()->id)
            ->assertSet('message', 'Mailing list deleted.')
            ->assertSee('No mailing lists yet.');

        $this->assertSame(0, EmailMailingList::count());
    }

    public function test_a_foreign_address_shows_a_plain_error(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        Livewire::test(MailingListManager::class, ['site' => $site])
            ->set('address', 'team@other.test')
            ->set('membersText', 'one@example.com')
            ->call('create')
            ->assertSet('error', 'The list address must belong to this site.')
            ->assertSet('message', '');

        $this->assertSame(0, EmailMailingList::count());
    }

    public function test_managing_lists_is_denied_without_permission(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $this->actingAs(User::factory()->create());

        Livewire::test(MailingListManager::class, ['site' => $site])
            ->set('address', 'team@example.test')
            ->set('membersText', 'one@example.com')
            ->call('create')
            ->assertForbidden();
    }
}
