<?php

namespace Tests\Unit;

use App\Livewire\Email\CreateEmailForwarder;
use App\Livewire\Email\EditEmailAccount;
use App\Livewire\Email\EmailAutoresponderManager;
use App\Livewire\Email\EmailDkimManager;
use App\Livewire\Email\EmailQuotaManager;
use App\Models\EmailAccount;
use App\Models\Site;
use App\Services\EmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

class EmailComponentActionTest extends UnitTestCase
{
    use RefreshDatabase;

    protected function makeAccount(Site $site): EmailAccount
    {
        return EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'info@'.$site->domain,
            'password' => 'secret123',
            'quota_mb' => 1024,
        ]);
    }

    public function test_forwarder_action_creates_catch_all_for_the_site(): void
    {
        Queue::fake();
        $site = Site::factory()->create();
        $service = app(EmailService::class);
        $component = app(CreateEmailForwarder::class);
        $component->mount($site);
        $component->is_catch_all = true;
        $component->destination = 'admin@example.com';

        $component->save($service);

        $this->assertDatabaseHas('email_forwarders', [
            'site_id' => $site->id,
            'source' => '@'.$site->domain,
            'destination' => 'admin@example.com',
        ]);
    }

    public function test_edit_account_action_updates_real_flags(): void
    {
        Queue::fake();
        $site = Site::factory()->create();
        $account = $this->makeAccount($site);
        $service = app(EmailService::class);
        $component = app(EditEmailAccount::class);
        $component->mount((string) $account->id, $service);
        $component->quota_mb = 2048;
        $component->enable_spam_filter = false;

        $component->save($service);

        $this->assertDatabaseHas('email_accounts', [
            'id' => $account->id,
            'quota_mb' => 2048,
            'spam_filter' => false,
        ]);
    }

    public function test_quota_action_updates_the_account(): void
    {
        Queue::fake();
        $site = Site::factory()->create();
        $account = $this->makeAccount($site);
        $service = app(EmailService::class);
        $component = app(EmailQuotaManager::class);
        $component->mount((string) $account->id, $service);
        $component->newQuota = 4096;

        $component->updateQuota($service);

        $this->assertDatabaseHas('email_accounts', ['id' => $account->id, 'quota_mb' => 4096]);
    }

    public function test_autoresponder_action_saves_enabled_flag(): void
    {
        Queue::fake();
        $site = Site::factory()->create();
        $account = $this->makeAccount($site);
        $service = app(EmailService::class);
        $component = app(EmailAutoresponderManager::class);
        $component->mount((string) $account->id, $service);
        $component->subject = 'Away';
        $component->message = 'Back soon';
        $component->start_date = now()->format('Y-m-d');
        $component->is_active = true;

        $component->save($service);

        $this->assertDatabaseHas('email_autoresponders', [
            'email_account_id' => $account->id,
            'subject' => 'Away',
            'enabled' => true,
        ]);
    }

    public function test_dkim_action_sets_up_keys_for_the_site(): void
    {
        Queue::fake();
        $site = Site::factory()->create();
        $service = app(EmailService::class);
        $component = app(EmailDkimManager::class);
        $component->mount($site, $service);

        $component->setupDkim($service);

        $this->assertDatabaseHas('email_dkim_keys', [
            'site_id' => $site->id,
            'domain' => $site->domain,
            'selector' => 'default',
        ]);
    }
}
