<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\SslCertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SslCertificateServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_expiring_certificates_are_sorted_and_unknown_certs_are_skipped(): void
    {
        $expired = Site::factory()->create(['domain' => 'expired.test']);
        $soon = Site::factory()->create(['domain' => 'soon.test']);
        $valid = Site::factory()->create(['domain' => 'valid.test']);
        $unknown = Site::factory()->create(['domain' => 'unknown.test']);

        $this->cacheCertificate($expired->domain, -2);
        $this->cacheCertificate($soon->domain, 10);
        $this->cacheCertificate($valid->domain, 90);
        $this->cacheCertificate($unknown->domain, null);

        $warnings = (new SslCertificateService)->getExpiringCertificates();

        $this->assertSame(['expired.test', 'soon.test'], array_column($warnings, 'domain'));
        $this->assertSame([-2, 10], array_column($warnings, 'days_remaining'));
        $this->assertTrue($warnings[0]['is_expired']);
        $this->assertFalse($warnings[1]['is_expired']);
        $this->assertSame($expired->id, $warnings[0]['site_id']);
    }

    public function test_panel_sites_are_not_reported(): void
    {
        $panel = Site::factory()->panel()->create(['domain' => 'panel.test']);
        $site = Site::factory()->create(['domain' => 'site.test']);

        $this->cacheCertificate($panel->domain, 1);
        $this->cacheCertificate($site->domain, 1);

        $warnings = (new SslCertificateService)->getExpiringCertificates();

        $this->assertSame(['site.test'], array_column($warnings, 'domain'));
    }

    public function test_dashboard_stats_count_certificates_without_a_cert_as_unknown(): void
    {
        $expired = Site::factory()->create(['domain' => 'expired.test']);
        $soon = Site::factory()->create(['domain' => 'soon.test']);
        $valid = Site::factory()->create(['domain' => 'valid.test']);
        $unknown = Site::factory()->create(['domain' => 'unknown.test']);

        $this->cacheCertificate($expired->domain, -1);
        $this->cacheCertificate($soon->domain, 5);
        $this->cacheCertificate($valid->domain, 120);
        $this->cacheCertificate($unknown->domain, null);

        $stats = (new SslCertificateService)->getDashboardStats();

        $this->assertSame(1, $stats['expired']);
        $this->assertSame(1, $stats['expiring_soon']);
        $this->assertSame(1, $stats['valid']);
        $this->assertSame(1, $stats['unknown']);
    }

    private function cacheCertificate(string $domain, ?int $daysRemaining): void
    {
        $info = $daysRemaining === null
            ? ['days_remaining' => 0, 'available' => false]
            : [
                'domain' => $domain,
                'issuer' => 'Test CA',
                'subject' => $domain,
                'valid_from' => now()->subDays(100)->toDateTimeString(),
                'valid_to' => now()->addDays($daysRemaining)->toDateTimeString(),
                'available' => true,
                'days_remaining' => $daysRemaining,
                'is_expired' => $daysRemaining <= 0,
                'is_expiring_soon' => $daysRemaining < 30,
                'fingerprint_sha256' => 'test',
                'subject_alt_names' => [],
            ];

        Cache::put("ssl_cert_{$domain}", $info, 3600);
    }
}
