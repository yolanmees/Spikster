<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\CertificateVerificationService;
use App\Services\SslCertificateService;
use Tests\TestCase;

class CertificateVerificationServiceTest extends TestCase
{
    public function test_matches_exact_names_and_single_label_wildcards(): void
    {
        $service = new CertificateVerificationService($this->createMock(SslCertificateService::class));

        $this->assertTrue($service->matchesHostname('www.example.test', ['*.example.test']));
        $this->assertTrue($service->matchesHostname('example.test', ['EXAMPLE.TEST.']));
        $this->assertFalse($service->matchesHostname('a.b.example.test', ['*.example.test']));
        $this->assertFalse($service->matchesHostname('other.test', ['example.test']));
        $this->assertFalse($service->matchesHostname('example.test', ['*']));
    }

    public function test_reports_a_missing_certificate(): void
    {
        $certificates = $this->createMock(SslCertificateService::class);
        $certificates->method('getCertificateInfo')->willReturn([
            'domain' => 'site.test',
            'available' => false,
            'is_expired' => false,
            'valid_to' => null,
            'subject' => null,
            'subject_alt_names' => [],
        ]);

        $service = new CertificateVerificationService($certificates);
        $result = $service->verify(Site::factory()->make(['domain' => 'site.test']));

        $this->assertSame([
            'checked' => false,
            'hostname_match' => false,
            'chain_valid' => false,
            'valid_to' => null,
            'errors' => ['No certificate found for this site.'],
        ], $result);
    }

    public function test_reports_a_valid_certificate(): void
    {
        $certificates = $this->createMock(SslCertificateService::class);
        $certificates->method('getCertificateInfo')->willReturn([
            'domain' => 'site.test',
            'available' => true,
            'is_expired' => false,
            'valid_to' => '2027-01-01 00:00:00',
            'subject' => 'site.test',
            'subject_alt_names' => ['site.test', 'www.site.test'],
        ]);
        $certificates->method('isChainValid')->willReturn(true);

        $service = new CertificateVerificationService($certificates);
        $result = $service->verify(Site::factory()->make(['domain' => 'www.site.test']));

        $this->assertSame([
            'checked' => true,
            'hostname_match' => true,
            'chain_valid' => true,
            'valid_to' => '2027-01-01 00:00:00',
            'errors' => [],
        ], $result);
    }

    public function test_reports_hostname_chain_and_expiry_errors(): void
    {
        $certificates = $this->createMock(SslCertificateService::class);
        $certificates->method('getCertificateInfo')->willReturn([
            'domain' => 'site.test',
            'available' => true,
            'is_expired' => true,
            'valid_to' => '2020-01-01 00:00:00',
            'subject' => 'other.test',
            'subject_alt_names' => ['other.test'],
        ]);
        $certificates->method('isChainValid')->willReturn(false);

        $service = new CertificateVerificationService($certificates);
        $result = $service->verify(Site::factory()->make(['domain' => 'site.test']));

        $this->assertFalse($result['hostname_match']);
        $this->assertFalse($result['chain_valid']);
        $this->assertSame([
            'Certificate does not cover site.test.',
            'Certificate chain is not trusted.',
            'Certificate has expired.',
        ], $result['errors']);
    }
}
