<?php

namespace Tests\Feature;

use App\Models\PanelSetting;
use App\Services\PanelDomainRestrictService;
use Tests\TestCase;

class PanelDomainRestrictTest extends TestCase
{
    public function test_default_open(): void
    {
        $svc = new PanelDomainRestrictService();
        $this->assertTrue($svc->isOpen());
        $this->assertNull($svc->current());
    }

    public function test_enable_sets_domain(): void
    {
        // bypass daemon by mocking verify
        $svc = $this->partialMock(PanelDomainRestrictService::class, function ($mock) {
            $mock->shouldReceive('verifyDomain')->andReturn(true);
        });
        $r = $svc->enable('panel.example.com');
        $this->assertTrue($r['ok']);
        $this->assertEquals('panel.example.com', PanelSetting::get(PanelDomainRestrictService::KEY));
    }

    public function test_disable_clears(): void
    {
        PanelSetting::set(PanelDomainRestrictService::KEY, 'panel.example.com');
        $svc = new PanelDomainRestrictService();
        $svc->disable();
        $this->assertNull(PanelSetting::get(PanelDomainRestrictService::KEY));
    }
}
