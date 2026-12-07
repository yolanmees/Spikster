<?php

namespace Tests\Unit;

use App\Jobs\Email\ProvisionDavSSH;
use App\Models\EmailAccount;
use App\Models\EmailQuotaUsage;
use App\Models\Site;
use App\Services\EmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

class EmailServiceTest extends UnitTestCase
{
    use RefreshDatabase;

    public function test_get_email_account_returns_account_or_null(): void
    {
        $site = Site::factory()->create();
        $account = EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'info@'.$site->domain,
            'password' => 'secret123',
        ]);

        $service = app(EmailService::class);

        $this->assertSame($account->id, $service->getEmailAccount((string) $account->id)->id);
        $this->assertNull($service->getEmailAccount('999999'));
    }

    public function test_dav_discovery_urls_use_the_site_domain(): void
    {
        $urls = EmailService::davDiscoveryUrls('example.test');

        $this->assertSame('https://example.test/.well-known/caldav', $urls['caldav_url']);
        $this->assertSame('https://example.test/.well-known/carddav', $urls['carddav_url']);
        $this->assertSame('https://example.test/caldav/', $urls['caldav_endpoint']);
        $this->assertSame('https://example.test/carddav/', $urls['carddav_endpoint']);
    }

    public function test_new_mailbox_gets_default_calendar_and_contacts_folders(): void
    {
        Queue::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);

        (app(EmailService::class))->createEmailAccount($site, [
            'email' => 'alice@example.test',
            'password' => 'secret123',
        ]);

        Queue::assertPushed(ProvisionDavSSH::class, function (ProvisionDavSSH $job) {
            return $job->domain === 'example.test' && $job->usernames === ['alice'];
        });
    }

    public function test_create_forwarder_accepts_domain_wide_catch_all(): void
    {
        Queue::fake();
        $site = Site::factory()->create();

        $forwarder = (app(EmailService::class))->createForwarder($site, [
            'source' => '@'.$site->domain,
            'destination' => 'admin@example.com',
            'keep_copy' => true,
        ]);

        $this->assertSame($site->id, $forwarder->site_id);
        $this->assertSame('@'.$site->domain, $forwarder->source);
        $this->assertTrue($forwarder->keep_copy);
    }

    public function test_get_quota_usage_exposes_view_fields(): void
    {
        $site = Site::factory()->create();
        $account = EmailAccount::create([
            'site_id' => $site->id,
            'email' => 'info@'.$site->domain,
            'password' => 'secret123',
            'quota_mb' => 2048,
        ]);
        EmailQuotaUsage::create([
            'email_account_id' => $account->id,
            'used_mb' => 1024,
            'messages_count' => 12,
            'checked_at' => now(),
        ]);

        $usage = (app(EmailService::class))->getQuotaUsage($account);

        $this->assertSame(1024, $usage['used_mb']);
        $this->assertSame('1.00 GB', $usage['used_formatted']);
        $this->assertSame('2.00 GB', $usage['quota_formatted']);
        $this->assertSame('1.00 GB', $usage['available_formatted']);
        $this->assertFalse($usage['is_warning']);
        $this->assertFalse($usage['is_critical']);
    }
}
