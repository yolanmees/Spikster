<?php

namespace Tests\Feature;

use App\Services\SiteBannerService;
use Tests\TestCase;

class SiteBannerTest extends TestCase
{
    public function test_saves_and_reads_banner(): void
    {
        $service = app(SiteBannerService::class);

        $service->save('Hello banner', true);

        $this->assertSame('Hello banner', $service->text());
        $this->assertTrue($service->isActive());
        $this->assertSame('Hello banner', $service->current());
    }

    public function test_empty_text_deactivates(): void
    {
        $service = app(SiteBannerService::class);

        $service->save('', true);

        $this->assertNull($service->current());
        $this->assertFalse($service->isActive());
    }

    public function test_inactive_not_shown(): void
    {
        $service = app(SiteBannerService::class);

        $service->save('Hello banner', false);

        $this->assertNull($service->current());
    }
}
