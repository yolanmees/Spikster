<?php

namespace Tests\Feature\Livewire;

use App\Jobs\Email\SetupMailTlsSSH;
use App\Livewire\Email\MailTlsManager;
use App\Models\Site;
use App\Models\User;
use App\Services\MailTlsService;
use App\Services\SslCertificateService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class MailTlsManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $certificates = $this->createMock(SslCertificateService::class);
        $certificates->method('getCertificateInfo')->willReturn([
            'available' => true,
            'days_remaining' => 42,
            'is_expired' => false,
        ]);
        $this->app->instance(SslCertificateService::class, $certificates);
    }

    public function test_card_shows_mail_certificate_status(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(MailTlsManager::class, ['site' => $site])
            ->assertSee('Valid for 42 more days')
            ->assertSee('https://example.test/webmail')
            ->assertSee('https://example.test/.well-known/caldav')
            ->assertSee('https://example.test/.well-known/carddav');
    }

    public function test_apply_queues_the_site_certificate_for_mail(): void
    {
        Queue::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(MailTlsManager::class, ['site' => $site])
            ->call('applyCertificate')
            ->assertSet('message', 'The site certificate has been queued for mail, webmail and DAV.')
            ->assertSet('error', false);

        Queue::assertPushed(SetupMailTlsSSH::class, fn (SetupMailTlsSSH $job) => $job->domain === 'example.test');
    }

    public function test_apply_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $tls = $this->createMock(MailTlsService::class);
        $tls->method('status')->willReturn([]);
        $tls->expects($this->never())->method('apply');
        $this->app->instance(MailTlsService::class, $tls);

        $user = User::factory()->create()->assignRole('Customer');
        $this->actingAs($user);

        Livewire::test(MailTlsManager::class, ['site' => $site])
            ->call('applyCertificate')
            ->assertForbidden();
    }
}
