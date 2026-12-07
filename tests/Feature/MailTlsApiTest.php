<?php

namespace Tests\Feature;

use App\Jobs\Email\SetupMailTlsSSH;
use App\Models\Site;
use App\Models\User;
use App\Services\SslCertificateService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MailTlsApiTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed(RolesAndPermissionsSeeder::class);

        $certificates = $this->createMock(SslCertificateService::class);
        $certificates->method('getCertificateInfo')->willReturn([
            'available' => true,
            'days_remaining' => 42,
            'is_expired' => false,
        ]);
        $this->app->instance(SslCertificateService::class, $certificates);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('tls-test')->plainTextToken];
    }

    public function test_certificate_status_is_returned_for_a_site(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->getJson("/api/sites/{$site->site_id}/email/tls", $this->headers)
            ->assertOk()
            ->assertJsonPath('tls.domain', 'example.test')
            ->assertJsonPath('tls.certificate_available', true)
            ->assertJsonPath('tls.days_remaining', 42)
            ->assertJsonPath('tls.webmail_url', 'https://example.test/webmail')
            ->assertJsonPath('tls.dav.caldav_url', 'https://example.test/.well-known/caldav');
    }

    public function test_apply_queues_the_certificate_for_the_site_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->postJson("/api/sites/{$site->site_id}/email/tls/apply", [], $this->headers)
            ->assertStatus(202)
            ->assertJsonPath('message', 'Mail certificate queued');

        Queue::assertPushed(SetupMailTlsSSH::class, fn (SetupMailTlsSSH $job) => $job->domain === 'example.test');
    }

    public function test_tls_routes_require_authentication(): void
    {
        $site = Site::factory()->create();

        $this->getJson("/api/sites/{$site->site_id}/email/tls")->assertUnauthorized();
        $this->postJson("/api/sites/{$site->site_id}/email/tls/apply")->assertUnauthorized();
    }
}
