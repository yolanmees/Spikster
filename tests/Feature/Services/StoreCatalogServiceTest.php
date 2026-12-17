<?php

namespace Tests\Feature\Services;

use App\Services\StoreCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreCatalogServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_returns_store_data(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [['key' => 'wordpress', 'display_name' => 'WordPress']],
            ], 200),
        ]);

        $service = new StoreCatalogService;
        $result = $service->snapshot();

        $this->assertFalse($result['offline']);
        $this->assertEquals(12345, $result['snapshot']);
        $this->assertCount(1, $result['packages']);
    }

    public function test_snapshot_falls_back_to_bundled_when_offline(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        config(['store.url' => 'http://nonexistent.test']);

        $service = new StoreCatalogService;
        $result = $service->snapshot();

        $this->assertTrue($result['offline']);
        $this->assertNotEmpty($result['packages']);
    }

    public function test_package_detail_returns_null_when_offline_and_no_cache(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        config(['store.url' => 'http://nonexistent.test']);

        $service = new StoreCatalogService;
        $result = $service->packageDetail('wordpress');

        $this->assertNull($result);
    }
}
