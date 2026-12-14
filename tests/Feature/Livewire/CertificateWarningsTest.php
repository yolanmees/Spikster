<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\CertificateWarnings;
use App\Services\SslCertificateService;
use Livewire\Livewire;
use Tests\TestCase;

class CertificateWarningsTest extends TestCase
{
    public function test_dashboard_shows_expired_and_expiring_certificates(): void
    {
        $service = $this->createMock(SslCertificateService::class);
        $service->method('getExpiringCertificates')->willReturn([
            ['site_id' => 1, 'domain' => 'expired.test', 'days_remaining' => -3, 'is_expired' => true],
            ['site_id' => 2, 'domain' => 'soon.test', 'days_remaining' => 5, 'is_expired' => false],
        ]);
        $this->app->instance(SslCertificateService::class, $service);

        Livewire::test(CertificateWarnings::class)
            ->assertSee('Certificate warnings')
            ->assertSee('expired.test')
            ->assertSee('Expired')
            ->assertSee('soon.test')
            ->assertSee('Expires in 5 days')
            ->assertSee(route('site.edit', 2), false);
    }

    public function test_dashboard_hides_section_when_all_certificates_are_valid(): void
    {
        $service = $this->createMock(SslCertificateService::class);
        $service->method('getExpiringCertificates')->willReturn([]);
        $this->app->instance(SslCertificateService::class, $service);

        Livewire::test(CertificateWarnings::class)
            ->assertDontSee('Certificate warnings');
    }

    public function test_refresh_reloads_the_warnings(): void
    {
        $service = $this->createMock(SslCertificateService::class);
        $service->expects($this->exactly(2))
            ->method('getExpiringCertificates')
            ->willReturn([
                ['site_id' => 7, 'domain' => 'still-expiring.test', 'days_remaining' => 5, 'is_expired' => false],
            ]);
        $this->app->instance(SslCertificateService::class, $service);

        Livewire::test(CertificateWarnings::class)
            ->call('load')
            ->assertSet('warnings.0.domain', 'still-expiring.test');
    }

    public function test_load_handles_null_result_gracefully(): void
    {
        $service = $this->createMock(SslCertificateService::class);
        $service->method('getExpiringCertificates')->willThrowException(new \RuntimeException('boom'));
        $this->app->instance(SslCertificateService::class, $service);

        Livewire::test(CertificateWarnings::class)
            ->assertSet('warnings', []);
    }
}
