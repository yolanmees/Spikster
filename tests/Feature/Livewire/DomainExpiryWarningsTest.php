<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\DomainExpiryWarnings;
use App\Services\DomainService;
use Livewire\Livewire;
use Tests\TestCase;

class DomainExpiryWarningsTest extends TestCase
{
    public function test_dashboard_shows_expired_and_expiring_domains(): void
    {
        $service = $this->createMock(DomainService::class);
        $service->method('getExpiringDomains')->willReturn([
            [
                'domain_id' => 'dom_expired',
                'domain' => 'expired.test',
                'expires_at' => '2026-11-30',
                'days_remaining' => -3,
                'is_expired' => true,
            ],
            [
                'domain_id' => 'dom_soon',
                'domain' => 'soon.test',
                'expires_at' => '2026-12-08',
                'days_remaining' => 5,
                'is_expired' => false,
            ],
        ]);
        $this->app->instance(DomainService::class, $service);

        Livewire::test(DomainExpiryWarnings::class)
            ->assertSee('Domain expiry warnings')
            ->assertSee('expired.test')
            ->assertSee('Expired')
            ->assertSee('soon.test')
            ->assertSee('Expires in 5 days')
            ->assertSee(route('domain.show', 'dom_soon'), false);
    }

    public function test_dashboard_hides_section_without_warnings(): void
    {
        $service = $this->createMock(DomainService::class);
        $service->method('getExpiringDomains')->willReturn([]);
        $this->app->instance(DomainService::class, $service);

        Livewire::test(DomainExpiryWarnings::class)
            ->assertDontSee('Domain expiry warnings');
    }

    public function test_refresh_reloads_the_warnings(): void
    {
        $service = $this->createMock(DomainService::class);
        $service->expects($this->exactly(2))
            ->method('getExpiringDomains')
            ->willReturn([
                [
                    'domain_id' => 'dom_soon',
                    'domain' => 'still-expiring.test',
                    'expires_at' => '2026-12-08',
                    'days_remaining' => 5,
                    'is_expired' => false,
                ],
            ]);
        $this->app->instance(DomainService::class, $service);

        Livewire::test(DomainExpiryWarnings::class)
            ->call('load')
            ->assertSet('warnings.0.domain', 'still-expiring.test');
    }

    public function test_load_handles_null_result_gracefully(): void
    {
        $service = $this->createMock(DomainService::class);
        $service->method('getExpiringDomains')->willThrowException(new \RuntimeException('boom'));
        $this->app->instance(DomainService::class, $service);

        Livewire::test(DomainExpiryWarnings::class)
            ->assertSet('warnings', []);
    }
}
