<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CertificateRenewalService;
use App\Services\DaemonService;
use App\Services\SslCertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class CertificateRenewalServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_wildcard_certificate_uses_the_saved_dns_renewal_config(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test', 'username' => 'webuser']);

        $certService = $this->createMock(SslCertificateService::class);
        $certService->method('getCertificateInfo')->willReturn([
            'subject_alt_names' => ['example.test', '*.example.test'],
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('renewWildcardSSL')
            ->with('example.test')
            ->willReturn(true);
        $daemon->expects($this->never())->method('enableSSL');

        $service = new CertificateRenewalService($certService, $daemon);

        $this->assertTrue($service->renewCertificate($site));
    }

    public function test_regular_certificate_keeps_the_http_challenge(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test', 'username' => 'webuser']);

        $certService = $this->createMock(SslCertificateService::class);
        $certService->method('getCertificateInfo')->willReturn([
            'subject_alt_names' => ['example.test', 'www.example.test'],
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('enableSSL')
            ->with('webuser', 'example.test')
            ->willReturn(true);
        $daemon->expects($this->never())->method('renewWildcardSSL');

        $service = new CertificateRenewalService($certService, $daemon);

        $this->assertTrue($service->renewCertificate($site));
    }

    public function test_wildcard_renewal_failure_is_reported_as_false(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $certService = $this->createMock(SslCertificateService::class);
        $certService->method('getCertificateInfo')->willReturn([
            'subject_alt_names' => ['*.example.test'],
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('renewWildcardSSL')->willThrowException(new RuntimeException('daemon down'));

        $service = new CertificateRenewalService($certService, $daemon);

        $this->assertFalse($service->renewCertificate($site));
    }
}
