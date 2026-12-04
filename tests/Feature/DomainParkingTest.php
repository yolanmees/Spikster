<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use App\Services\DomainService;
use Tests\TestCase;

class DomainParkingTest extends TestCase
{
    public function test_domain_can_be_parked_from_the_domain_page(): void
    {
        $domain = Domain::factory()->create(['domain' => 'parked.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('parkDomain')
            ->with('parked.test')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'parked'])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success');

        $fresh = $domain->fresh();
        $this->assertSame(DomainService::PURPOSE_PARKED, $fresh->purpose);
        $this->assertNull($fresh->site_id);
    }

    public function test_failed_parking_keeps_the_old_purpose(): void
    {
        $domain = Domain::factory()->create(['domain' => 'failed-park.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('parkDomain')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'parked'])
            ->assertSessionHas('error');

        $this->assertSame(DomainService::PURPOSE_WEB, $domain->fresh()->purpose);
    }

    public function test_switching_away_from_parking_removes_the_vhost(): void
    {
        $domain = Domain::factory()->create([
            'domain' => 'unpark.test',
            'purpose' => DomainService::PURPOSE_PARKED,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('unparkDomain')
            ->with('unpark.test')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'web'])
            ->assertSessionHas('success');

        $this->assertSame(DomainService::PURPOSE_WEB, $domain->fresh()->purpose);
    }

    public function test_failed_unparking_keeps_the_parking_purpose(): void
    {
        $domain = Domain::factory()->create([
            'domain' => 'failed-unpark.test',
            'purpose' => DomainService::PURPOSE_PARKED,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('unparkDomain')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'dns'])
            ->assertSessionHas('error');

        $this->assertSame(DomainService::PURPOSE_PARKED, $domain->fresh()->purpose);
    }

    public function test_primary_domain_cannot_be_parked(): void
    {
        $domain = Domain::factory()->primary()->create(['domain' => 'primary-park.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('parkDomain');
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'parked'])
            ->assertSessionHas('error');

        $this->assertSame(DomainService::PURPOSE_WEB, $domain->fresh()->purpose);
    }

    public function test_site_domain_cannot_be_parked(): void
    {
        Site::factory()->create(['domain' => 'site-park.test']);
        $domain = Domain::factory()->create(['domain' => 'site-park.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('parkDomain');
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'parked'])
            ->assertSessionHas('error');

        $this->assertSame(DomainService::PURPOSE_WEB, $domain->fresh()->purpose);
    }

    public function test_wildcard_domain_cannot_be_parked(): void
    {
        $domain = Domain::factory()->create(['domain' => '*.wild-park.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('parkDomain');
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'parked'])
            ->assertSessionHas('error');

        $this->assertSame(DomainService::PURPOSE_WEB, $domain->fresh()->purpose);
    }

    public function test_domain_page_shows_parking_option_and_info(): void
    {
        $domain = Domain::factory()->create(['domain' => 'option-park.test']);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Parking page');

        $domain->update(['purpose' => DomainService::PURPOSE_PARKED]);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('This domain serves a simple parking page');
    }
}
