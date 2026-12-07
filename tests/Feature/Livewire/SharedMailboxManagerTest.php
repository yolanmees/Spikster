<?php

namespace Tests\Feature\Livewire;

use App\Jobs\Email\SetMailboxAclSSH;
use App\Livewire\Email\EditEmailAccount;
use App\Livewire\Email\EmailAccountsTable;
use App\Livewire\Email\SharedMailboxAccess;
use App\Livewire\Email\SharedMailboxManager;
use App\Models\EmailAccount;
use App\Models\EmailAccountShare;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SharedMailboxManagerTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $delegate;

    private Site $site;

    private EmailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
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
        ]);
        $this->actingAs($this->manager);
    }

    public function test_manager_can_share_and_remove_a_mailbox(): void
    {
        Livewire::test(SharedMailboxManager::class, ['site' => $this->site])
            ->set('accountId', $this->account->id)
            ->set('userEmail', $this->delegate->email)
            ->set('access', 'manage')
            ->call('grant')
            ->assertSet('message', 'Mailbox access saved.')
            ->assertSee($this->delegate->email);

        $share = EmailAccountShare::firstOrFail();
        $this->assertSame('manage', $share->access);

        Livewire::test(SharedMailboxManager::class, ['site' => $this->site])
            ->set('accountId', $this->account->id)
            ->call('revoke', $share->id)
            ->assertSet('message', 'Mailbox access removed.');

        $this->assertSame(0, EmailAccountShare::count());
    }

    public function test_manager_sees_a_plain_error_for_an_unknown_user(): void
    {
        Livewire::test(SharedMailboxManager::class, ['site' => $this->site])
            ->set('accountId', $this->account->id)
            ->set('userEmail', 'missing@example.test')
            ->call('grant')
            ->assertSet('error', 'No panel user has this email address.')
            ->assertSet('message', '');

        $this->assertSame(0, EmailAccountShare::count());
    }

    public function test_delegate_only_sees_shared_mailboxes(): void
    {
        $other = EmailAccount::create([
            'site_id' => $this->site->id,
            'email' => 'other@'.$this->site->domain,
            'password' => 'secret123',
        ]);
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'read',
        ]);

        $this->actingAs($this->delegate);

        Livewire::test(SharedMailboxManager::class, ['site' => $this->site])
            ->assertSet('canManage', false)
            ->assertSee($this->account->email)
            ->assertDontSeeHtml($other->email);

        Livewire::test(EmailAccountsTable::class, ['site' => $this->site])
            ->assertSee($this->account->email)
            ->assertDontSeeHtml($other->email);
    }

    public function test_read_delegate_cannot_change_the_mailbox(): void
    {
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'read',
        ]);
        $this->actingAs($this->delegate);

        Livewire::test(EditEmailAccount::class, ['accountId' => (string) $this->account->id])
            ->assertForbidden();

        Livewire::test(SharedMailboxManager::class, ['site' => $this->site])
            ->set('accountId', $this->account->id)
            ->call('grant')
            ->assertForbidden();
    }

    public function test_manage_delegate_can_change_the_mailbox(): void
    {
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'manage',
        ]);
        $this->actingAs($this->delegate);

        Livewire::test(EditEmailAccount::class, ['accountId' => (string) $this->account->id])
            ->set('quota_mb', 2048)
            ->call('save', app(EmailService::class))
            ->assertSet('quota_mb', 2048);

        $this->assertDatabaseHas('email_accounts', [
            'id' => $this->account->id,
            'quota_mb' => 2048,
        ]);
    }

    public function test_sharing_queues_a_dovecot_acl_for_the_delegate(): void
    {
        Bus::fake();
        Queue::fake();

        Livewire::test(SharedMailboxManager::class, ['site' => $this->site])
            ->set('accountId', $this->account->id)
            ->set('userEmail', $this->delegate->email)
            ->set('access', 'manage')
            ->call('grant');

        Bus::assertDispatched(SetMailboxAclSSH::class, fn (SetMailboxAclSSH $job) => $job->access === 'manage');
    }

    public function test_delegate_can_see_webmail_and_mail_client_login_details(): void
    {
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'read',
        ]);
        $this->actingAs($this->delegate);

        Livewire::test(SharedMailboxAccess::class, ['site' => $this->site])
            ->set('accountId', $this->account->id)
            ->call('open')
            ->assertSet('message', 'Use your panel password with the login name below.')
            ->assertSee(strtolower($this->account->email).'*'.strtolower($this->delegate->email))
            ->assertSee('993');
    }

    public function test_user_without_a_share_cannot_open_a_mailbox(): void
    {
        $this->actingAs($this->delegate);

        Livewire::test(SharedMailboxAccess::class, ['site' => $this->site])
            ->set('accountId', $this->account->id)
            ->call('open')
            ->assertSet('error', 'Choose a mailbox shared with you.')
            ->assertSet('settings', []);
    }
}
