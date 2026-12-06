<?php

namespace Tests\Feature\Livewire;

use App\Jobs\Email\UpdateAutoResponderSSH;
use App\Jobs\Email\UpdateEmailFiltersSSH;
use App\Jobs\Email\UpdateEmailQuotaSSH;
use App\Livewire\Email\SharedMailboxSettings;
use App\Models\EmailAccount;
use App\Models\EmailAccountShare;
use App\Models\EmailAutoresponder;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SharedMailboxSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $delegate;

    private Site $site;

    private EmailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Queue::fake();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->manager = User::factory()->create()->assignRole('Super Admin');
        $this->delegate = User::factory()->create();
        $this->site = Site::factory()->create();
        $this->account = EmailAccount::create([
            'site_id' => $this->site->id,
            'email' => 'info@'.$this->site->domain,
            'password' => 'secret123',
            'quota_mb' => 1024,
            'spam_filter' => true,
            'spam_score' => 5.0,
            'antivirus' => true,
        ]);
        $this->actingAs($this->manager);
    }

    public function test_manager_can_change_quota_and_mail_filters(): void
    {
        Livewire::test(SharedMailboxSettings::class, ['site' => $this->site])
            ->assertSee($this->account->email)
            ->set('accountId', $this->account->id)
            ->assertSet('hasDetails', true)
            ->set('quota_mb', 2048)
            ->set('spam_filter', false)
            ->set('spam_score', 3.5)
            ->set('antivirus', false)
            ->set('is_active', false)
            ->call('saveFilters')
            ->assertSet('status', 'Mailbox settings saved.');

        $this->assertDatabaseHas('email_accounts', [
            'id' => $this->account->id,
            'quota_mb' => 2048,
            'spam_filter' => false,
            'spam_score' => 3.5,
            'antivirus' => false,
            'active' => false,
        ]);
        Bus::assertDispatched(UpdateEmailQuotaSSH::class);
        Bus::assertDispatched(UpdateEmailFiltersSSH::class);
    }

    public function test_manage_delegate_can_save_quota_filters_and_autoresponder(): void
    {
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'manage',
        ]);
        $this->actingAs($this->delegate);

        Livewire::test(SharedMailboxSettings::class, ['site' => $this->site])
            ->assertSee($this->account->email)
            ->set('accountId', $this->account->id)
            ->set('quota_mb', 2048)
            ->set('spam_filter', false)
            ->call('saveFilters')
            ->assertSet('status', 'Mailbox settings saved.')
            ->set('subject', 'Away')
            ->set('message', 'I am away today.')
            ->set('start_date', now()->format('Y-m-d'))
            ->set('end_date', now()->addDays(3)->format('Y-m-d'))
            ->set('auto_enabled', true)
            ->call('saveAutoresponder')
            ->assertSet('status', 'Autoresponder saved.')
            ->assertSet('hasAutoresponder', true)
            ->call('disableAutoresponder')
            ->assertSet('status', 'Autoresponder disabled.');

        $this->assertDatabaseHas('email_accounts', [
            'id' => $this->account->id,
            'quota_mb' => 2048,
            'spam_filter' => false,
        ]);
        $this->assertDatabaseHas('email_autoresponders', [
            'email_account_id' => $this->account->id,
            'subject' => 'Away',
            'enabled' => false,
        ]);
        Bus::assertDispatched(UpdateAutoResponderSSH::class);
    }

    public function test_delegate_sees_only_mailboxes_they_can_manage(): void
    {
        $other = EmailAccount::create([
            'site_id' => $this->site->id,
            'email' => 'other@'.$this->site->domain,
            'password' => 'secret123',
        ]);
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'manage',
        ]);
        EmailAccountShare::create([
            'email_account_id' => $other->id,
            'user_id' => $this->delegate->id,
            'access' => 'read',
        ]);
        $this->actingAs($this->delegate);

        Livewire::test(SharedMailboxSettings::class, ['site' => $this->site])
            ->assertSee($this->account->email)
            ->assertDontSeeHtml($other->email);
    }

    public function test_read_delegate_cannot_change_mailbox_settings(): void
    {
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'read',
        ]);
        $this->actingAs($this->delegate);

        Livewire::test(SharedMailboxSettings::class, ['site' => $this->site])
            ->assertSet('accounts', [])
            ->set('accountId', $this->account->id)
            ->call('saveFilters')
            ->assertSet('error', 'Choose a mailbox you can manage.')
            ->call('saveAutoresponder')
            ->assertSet('error', 'Choose a mailbox you can manage.');

        $this->assertDatabaseHas('email_accounts', [
            'id' => $this->account->id,
            'quota_mb' => 1024,
            'spam_filter' => true,
        ]);
        $this->assertSame(0, EmailAutoresponder::count());
    }

    public function test_a_delegate_cannot_use_a_forced_account_id(): void
    {
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'read',
        ]);
        $this->actingAs($this->delegate);

        Livewire::test(SharedMailboxSettings::class, ['site' => $this->site])
            ->set('accounts', [['id' => $this->account->id, 'email' => $this->account->email]])
            ->set('accountId', $this->account->id)
            ->call('saveFilters')
            ->assertForbidden();

        $this->assertDatabaseHas('email_accounts', [
            'id' => $this->account->id,
            'quota_mb' => 1024,
        ]);
    }
}
