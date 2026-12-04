<?php

namespace Tests\Unit;

use App\Models\Domain;
use App\Models\Site;
use App\Services\DomainService;
use Tests\TestCase;

class DomainParkingPurposeTest extends TestCase
{
    public function test_parking_is_a_valid_purpose_with_a_readable_label(): void
    {
        $this->assertContains(DomainService::PURPOSE_PARKED, DomainService::PURPOSES);
        $this->assertSame(DomainService::PURPOSE_PARKED, DomainService::normalizePurpose(' PARKED '));
        $this->assertSame('Parking page', DomainService::purposeOptions()[DomainService::PURPOSE_PARKED]);
        $this->assertSame('Parking page', DomainService::purposeLabel(DomainService::PURPOSE_PARKED));
    }

    public function test_parking_clears_the_site_link(): void
    {
        $site = Site::factory()->create();
        $service = new DomainService;

        $created = $service->createDomain([
            'domain' => 'created-parked.test',
            'server_id' => $site->server_id,
            'site_id' => $site->site_id,
            'purpose' => DomainService::PURPOSE_PARKED,
        ]);

        $this->assertSame(DomainService::PURPOSE_PARKED, $created->purpose);
        $this->assertNull($created->site_id);

        $domain = Domain::factory()->forSite($site)->create(['domain' => 'changed-parked.test']);
        $parked = $service->setPurpose($domain, DomainService::PURPOSE_PARKED);

        $this->assertSame(DomainService::PURPOSE_PARKED, $parked->purpose);
        $this->assertNull($parked->site_id);
    }
}
