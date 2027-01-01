<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EmergencyBlockService;
use App\Services\SiteBannerService;
use Tests\TestCase;

class EmergencyBlockTest extends TestCase
{
    public function test_inactive_by_default(): void
    {
        $service = app(EmergencyBlockService::class);

        $this->assertFalse($service->isActive());
    }

    public function test_enable_and_disable(): void
    {
        $service = app(EmergencyBlockService::class);

        $service->enable();
        $this->assertTrue($service->isActive());

        $service->disable();
        $this->assertFalse($service->isActive());
    }

    public function test_catalog_blocked_when_active(): void
    {
        app(EmergencyBlockService::class)->enable();
        app(SiteBannerService::class)->save('Store closed', true);

        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/apps');

        $response->assertStatus(503);
    }

    public function test_catalog_available_when_inactive(): void
    {
        app(EmergencyBlockService::class)->disable();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/apps');

        $response->assertOk();
    }
}
