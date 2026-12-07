<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CloudflareService;
use App\Services\DaemonService;
use App\Services\WildcardCertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class WildcardCertificateServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.cloudflare.api_token', 'abcdefghijklmnopqrstuvwxyz0123456789');
    }

    public function test_issue_sends_the_saved_token_and_domain_to_the_daemon(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test', 'username' => 'webuser']);

        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $this->app->instance(CloudflareService::class, $cloudflare);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('issueWildcardSSL')
            ->with('webuser', 'example.test', 'abcdefghijklmnopqrstuvwxyz0123456789')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $service = new WildcardCertificateService($cloudflare, $daemon);

        $this->assertTrue($service->issue($site, 'example.test'));
    }

    public function test_issue_rejects_a_domain_from_another_site(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('issueWildcardSSL');

        $service = new WildcardCertificateService($cloudflare, $daemon);

        $this->expectException(\InvalidArgumentException::class);

        $service->issue($site, 'other.test');
    }

    public function test_issue_rejects_a_wildcard_or_unsafe_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('issueWildcardSSL');

        $service = new WildcardCertificateService($cloudflare, $daemon);

        foreach (['*.example.test', 'bad;domain', 'com'] as $domain) {
            try {
                $service->issue($site, $domain);
                $this->fail('Expected an invalid domain exception for '.$domain);
            } catch (\InvalidArgumentException) {
                // expected
            }
        }
    }

    public function test_issue_requires_a_cloudflare_token(): void
    {
        config()->set('services.cloudflare.api_token', null);
        $site = Site::factory()->create(['domain' => 'example.test']);

        $cloudflare = $this->createMock(CloudflareService::class);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('issueWildcardSSL');

        $service = new WildcardCertificateService($cloudflare, $daemon);

        $this->expectException(RuntimeException::class);

        $service->issue($site, 'example.test');
    }

    public function test_issue_returns_false_when_the_daemon_fails(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $cloudflare = $this->createMock(CloudflareService::class);
        $cloudflare->method('isConfigured')->willReturn(true);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('issueWildcardSSL')->willReturn(false);

        $service = new WildcardCertificateService($cloudflare, $daemon);

        $this->assertFalse($service->issue($site, 'example.test'));
    }
}
