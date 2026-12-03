<?php

namespace Tests\Unit;

use App\Models\Domain;
use App\Services\DomainService;
use Tests\TestCase;

class DomainExpiryServiceTest extends TestCase
{
    public function test_warnings_contain_expired_and_soon_domains_in_date_order(): void
    {
        $expired = Domain::factory()->create([
            'domain' => 'expired.test',
            'expires_at' => now()->subDays(3)->toDateString(),
        ]);
        $soon = Domain::factory()->create([
            'domain' => 'soon.test',
            'expires_at' => now()->addDays(5)->toDateString(),
        ]);
        Domain::factory()->create([
            'domain' => 'valid.test',
            'expires_at' => now()->addDays(90)->toDateString(),
        ]);
        Domain::factory()->create(['domain' => 'unset.test']);

        $warnings = (new DomainService)->getExpiringDomains();

        $this->assertSame(['expired.test', 'soon.test'], array_column($warnings, 'domain'));
        $this->assertSame([-3, 5], array_column($warnings, 'days_remaining'));
        $this->assertTrue($warnings[0]['is_expired']);
        $this->assertFalse($warnings[1]['is_expired']);
        $this->assertSame($expired->domain_id, $warnings[0]['domain_id']);
        $this->assertSame($soon->expires_at->toDateString(), $warnings[1]['expires_at']);
    }

    public function test_window_can_be_changed(): void
    {
        Domain::factory()->create([
            'domain' => 'week.test',
            'expires_at' => now()->addDays(7)->toDateString(),
        ]);
        Domain::factory()->create([
            'domain' => 'later.test',
            'expires_at' => now()->addDays(10)->toDateString(),
        ]);

        $service = new DomainService;

        $this->assertSame(['week.test'], array_column($service->getExpiringDomains(7), 'domain'));
        $this->assertSame(['week.test', 'later.test'], array_column($service->getExpiringDomains(10), 'domain'));
    }

    public function test_expiry_status_is_null_without_a_date(): void
    {
        $domain = Domain::factory()->create(['domain' => 'unset.test']);

        $this->assertNull((new DomainService)->getExpiryStatus($domain));
    }

    public function test_expiry_status_reports_one_day_correctly(): void
    {
        $domain = Domain::factory()->create([
            'domain' => 'tomorrow.test',
            'expires_at' => now()->addDay()->toDateString(),
        ]);

        $status = (new DomainService)->getExpiryStatus($domain);

        $this->assertSame(1, $status['days_remaining']);
        $this->assertFalse($status['is_expired']);
    }
}
