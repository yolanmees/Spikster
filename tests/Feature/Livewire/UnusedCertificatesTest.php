<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\UnusedCertificates;
use App\Services\UnusedCertificateService;
use Livewire\Livewire;
use Tests\TestCase;

class UnusedCertificatesTest extends TestCase
{
    public function test_dashboard_shows_unused_certificates(): void
    {
        $service = $this->createMock(UnusedCertificateService::class);
        $service->method('find')->willReturn([
            ['domain' => 'old.test', 'path' => '/etc/letsencrypt/live/old.test'],
        ]);
        $this->app->instance(UnusedCertificateService::class, $service);

        Livewire::test(UnusedCertificates::class)
            ->assertSee('Unused certificates')
            ->assertSee('old.test')
            ->assertSee('/etc/letsencrypt/live/old.test', false);
    }

    public function test_dashboard_hides_section_when_all_certificates_are_used(): void
    {
        $service = $this->createMock(UnusedCertificateService::class);
        $service->method('find')->willReturn([]);
        $this->app->instance(UnusedCertificateService::class, $service);

        Livewire::test(UnusedCertificates::class)
            ->assertDontSee('Unused certificates');
    }

    public function test_refresh_reloads_the_certificates(): void
    {
        $service = $this->createMock(UnusedCertificateService::class);
        $service->expects($this->exactly(2))
            ->method('find')
            ->willReturn([
                ['domain' => 'old.test', 'path' => '/etc/letsencrypt/live/old.test'],
            ]);
        $this->app->instance(UnusedCertificateService::class, $service);

        Livewire::test(UnusedCertificates::class)
            ->call('load')
            ->assertSet('certificates.0.domain', 'old.test');
    }

    public function test_load_handles_null_result_gracefully(): void
    {
        $service = $this->createMock(UnusedCertificateService::class);
        $service->method('find')->willThrowException(new \RuntimeException('boom'));
        $this->app->instance(UnusedCertificateService::class, $service);

        Livewire::test(UnusedCertificates::class)
            ->assertSet('certificates', []);
    }
}
