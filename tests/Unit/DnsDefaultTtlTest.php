<?php

namespace Tests\Unit;

use App\Services\DomainService;
use Tests\TestCase;

class DnsDefaultTtlTest extends TestCase
{
    public function test_record_uses_override_when_set(): void
    {
        $service = new DomainService;

        $this->assertSame(600, $service->recordTtl(600, 7200));
    }

    public function test_record_uses_zone_default_when_no_override_is_set(): void
    {
        $service = new DomainService;

        $this->assertSame(7200, $service->recordTtl(null, 7200));
    }

    public function test_record_falls_back_to_classic_default(): void
    {
        $service = new DomainService;

        $this->assertSame(DomainService::DEFAULT_TTL, $service->recordTtl(null, null));
    }

    public function test_out_of_range_values_are_ignored(): void
    {
        $service = new DomainService;

        $this->assertSame(7200, $service->recordTtl(59, 7200));
        $this->assertSame(DomainService::DEFAULT_TTL, $service->recordTtl(86401, 59));
    }
}
