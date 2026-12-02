<?php

namespace Tests\Unit;

use App\Http\Controllers\ConfController;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConfControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_node_js_pads_port_as_string(): void
    {
        Storage::fake();
        Storage::put('cipi/host_nodejs.conf', 'listen ???PORT???;');

        $site = Site::factory()->create(['id' => 42]);

        $response = (new ConfController)->hostNodeJs($site->site_id);

        $this->assertSame('listen 4200;', $response->getContent());
    }
}
