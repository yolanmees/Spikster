<?php

namespace Tests\Unit;

use App\Jobs\Email\DeleteMailboxAclSSH;
use App\Jobs\Email\SetMailboxAclSSH;
use App\Jobs\Email\SetMasterPasswordSSH;
use App\Models\EmailAccount;
use App\Models\EmailAccountShare;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailAccountShareService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;

class EmailAccountShareServiceTest extends UnitTestCase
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

    public function test_grant_and_revoke_change_access(): void
    {
        $service = new EmailAccountShareService;

        $share = $service->grant($this->manager, $this->account, strtoupper($this->delegate->email), 'manage');

        $this->assertSame($this->delegate->id, $share->user_id);
        $this->assertSame('manage', $share->access);
        $this->assertTrue($service->canView($this->account, $this->delegate));
        $this->assertTrue($service->canManage($this->account, $this->delegate));
        $this->assertSame('manage', $service->accessFor($this->account, $this->delegate));
        $this->assertCount(1, $service->visibleAccounts($this->site, $this->delegate));
        $this->assertSame([$this->account->id], $service->manageableAccountIds($this->site, $this->delegate));

        $service->revoke($this->manager, $this->account, $share->id);

        $this->assertSame(0, EmailAccountShare::count());
        $this->assertFalse($service->canView($this->account, $this->delegate));
        $this->assertSame('none', $service->accessFor($this->account, $this->delegate));
    }

    public function test_read_access_does_not_allow_changes(): void
    {
        $service = new EmailAccountShareService;
        $service->grant($this->manager, $this->account, $this->delegate->email, 'read');

        $this->assertTrue($service->canView($this->account, $this->delegate));
        $this->assertFalse($service->canManage($this->account, $this->delegate));
        $this->assertSame([], $service->manageableAccountIds($this->site, $this->delegate));
    }

    public function test_grant_updates_existing_share(): void
    {
        $service = new EmailAccountShareService;
        $service->grant($this->manager, $this->account, $this->delegate->email, 'read');
        $share = $service->grant($this->manager, $this->account, $this->delegate->email, 'manage');

        $this->assertSame(1, EmailAccountShare::count());
        $this->assertSame('manage', $share->access);
    }

    public function test_grant_rejects_unknown_user_and_bad_access(): void
    {
        $service = new EmailAccountShareService;

        try {
            $service->grant($this->manager, $this->account, 'missing@example.test', 'read');
            $this->fail('Unknown user should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('email', $exception->errors());
        }

        try {
            $service->grant($this->manager, $this->account, $this->delegate->email, 'admin');
            $this->fail('Unknown access level should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('access', $exception->errors());
        }

        $this->assertSame(0, EmailAccountShare::count());
    }

    public function test_grant_rejects_user_who_already_has_full_access(): void
    {
        $service = new EmailAccountShareService;
        $owner = User::factory()->create();
        $this->site->server->update(['user_id' => $owner->id]);

        try {
            $service->grant($this->manager, $this->account, $owner->email, 'read');
            $this->fail('Server owner should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('email', $exception->errors());
        }
    }

    public function test_delegate_without_permission_cannot_grant(): void
    {
        $service = new EmailAccountShareService;

        $this->expectException(AuthorizationException::class);
        $service->grant($this->delegate, $this->account, $this->delegate->email, 'read');
    }

    public function test_visible_accounts_only_shows_shared_mailboxes(): void
    {
        $service = new EmailAccountShareService;
        $other = EmailAccount::create([
            'site_id' => $this->site->id,
            'email' => 'other@'.$this->site->domain,
            'password' => 'secret123',
        ]);
        $service->grant($this->manager, $this->account, $this->delegate->email, 'read');

        $visible = $service->visibleAccounts($this->site, $this->delegate);

        $this->assertCount(1, $visible);
        $this->assertSame($this->account->id, $visible->first()->id);
        $this->assertNotSame($other->id, $visible->first()->id);
    }

    public function test_grant_queues_the_dovecot_acl_and_master_password(): void
    {
        $service = new EmailAccountShareService;

        $share = $service->grant($this->manager, $this->account, $this->delegate->email, 'read');

        Bus::assertDispatched(SetMailboxAclSSH::class, fn (SetMailboxAclSSH $job) => $job->owner === $this->account->email
            && $job->delegate === $this->delegate->email
            && $job->access === 'read');
        Bus::assertDispatched(SetMasterPasswordSSH::class, fn (SetMasterPasswordSSH $job) => $job->email === $this->delegate->email
            && str_starts_with($job->passwordHash, '{BCRYPT}'));
        $this->assertSame(1, $share->id);
    }

    public function test_revoke_queues_an_acl_removal(): void
    {
        $service = new EmailAccountShareService;
        $share = $service->grant($this->manager, $this->account, $this->delegate->email, 'manage');
        Bus::fake();

        $service->revoke($this->manager, $this->account, $share->id);

        Bus::assertDispatched(DeleteMailboxAclSSH::class, fn (DeleteMailboxAclSSH $job) => $job->owner === $this->account->email
            && $job->delegate === $this->delegate->email);
    }

    public function test_read_access_still_maps_to_a_shared_imap_login(): void
    {
        $service = new EmailAccountShareService;
        $service->grant($this->manager, $this->account, $this->delegate->email, 'read');

        $settings = $service->clientSettings($this->account, $this->delegate);

        $this->assertSame(
            strtolower($this->account->email).'*'.strtolower($this->delegate->email),
            $settings['username']
        );
        $this->assertSame(993, $settings['imap_port']);
        $this->assertSame(587, $settings['smtp_port']);
    }
}
