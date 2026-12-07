<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Models\User;
use App\Services\BulkCertificateRenewalService;
use App\Services\CertificateRenewalService;
use Database\Seeders\RolesAndPermissionsSeeder;

class BulkCertificateRenewalServiceTest extends UnitTestCase
{
    /** @var array<int, string> */
    private array $renewed = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->renewed = [];
    }

    public function test_renews_a_certificate_for_each_selected_site(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();
        $this->captureRenewals();

        $outcome = $this->service()->renew([$first->site_id, $second->site_id], $this->admin());

        $this->assertSame(2, $outcome['renewed']);
        $this->assertSame(0, $outcome['skipped']);
        $this->assertSame(0, $outcome['failed']);
        $this->assertSame([$first->site_id, $second->site_id], $this->renewed);
        $this->assertSame(['renewed', 'renewed'], array_column($outcome['results'], 'status'));
    }

    public function test_skips_panel_sites(): void
    {
        $site = Site::factory()->create();
        $panel = Site::factory()->panel()->create();
        $this->captureRenewals();

        $outcome = $this->service()->renew([$site->site_id, $panel->site_id], $this->admin());

        $this->assertSame(1, $outcome['renewed']);
        $this->assertSame(1, $outcome['skipped']);
        $this->assertSame([$site->site_id], $this->renewed);
    }

    public function test_skips_sites_without_ssl_access(): void
    {
        $site = Site::factory()->create();
        $renewal = $this->createMock(CertificateRenewalService::class);
        $renewal->expects($this->never())->method('renewCertificate');
        $this->app->instance(CertificateRenewalService::class, $renewal);

        $outcome = $this->service()->renew([$site->site_id], User::factory()->create());

        $this->assertSame(0, $outcome['renewed']);
        $this->assertSame(1, $outcome['skipped']);
        $this->assertSame('skipped', $outcome['results'][0]['status']);
    }

    public function test_counts_a_failed_renewal_without_stopping_other_sites(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();
        $renewal = $this->createMock(CertificateRenewalService::class);
        $renewal->method('renewCertificate')->willReturnCallback(
            fn (Site $site): bool => $site->is($first) ? false : true
        );
        $this->app->instance(CertificateRenewalService::class, $renewal);

        $outcome = $this->service()->renew([$first->site_id, $second->site_id], $this->admin());

        $this->assertSame(1, $outcome['renewed']);
        $this->assertSame(1, $outcome['failed']);
        $this->assertSame(['failed', 'renewed'], array_column($outcome['results'], 'status'));
    }

    public function test_keeps_going_when_a_renewal_call_throws(): void
    {
        $site = Site::factory()->create();
        $renewal = $this->createMock(CertificateRenewalService::class);
        $renewal->method('renewCertificate')->willThrowException(new \RuntimeException('daemon down'));
        $this->app->instance(CertificateRenewalService::class, $renewal);

        $outcome = $this->service()->renew([$site->site_id], $this->admin());

        $this->assertSame(0, $outcome['renewed']);
        $this->assertSame(1, $outcome['failed']);
    }

    public function test_ignores_an_empty_selection(): void
    {
        $renewal = $this->createMock(CertificateRenewalService::class);
        $renewal->expects($this->never())->method('renewCertificate');
        $this->app->instance(CertificateRenewalService::class, $renewal);

        $outcome = $this->service()->renew(['', ''], $this->admin());

        $this->assertSame(0, $outcome['renewed']);
        $this->assertSame([], $outcome['results']);
    }

    private function service(): BulkCertificateRenewalService
    {
        return app(BulkCertificateRenewalService::class);
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('Super Admin');
    }

    private function captureRenewals(): void
    {
        $renewal = $this->createMock(CertificateRenewalService::class);
        $renewal->method('renewCertificate')->willReturnCallback(
            function (Site $site): bool {
                $this->renewed[] = (string) $site->site_id;

                return true;
            }
        );
        $this->app->instance(CertificateRenewalService::class, $renewal);
    }
}
