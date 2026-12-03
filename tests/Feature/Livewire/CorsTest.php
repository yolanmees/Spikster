<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Cors;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_stores_the_cors_rule(): void
    {
        $site = Site::factory()->create(['cors' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCors')
            ->with($site->username, ['https://example.com'], ['GET', 'POST'])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Cors::class, ['site' => $site])
            ->set('origins', ['https://example.com'])
            ->set('methods', ['GET', 'POST'])
            ->call('save')
            ->assertSet('site.cors', ['origins' => ['https://example.com'], 'methods' => ['GET', 'POST']])
            ->assertSee('CORS saved.');
    }

    public function test_clear_removes_the_cors_rule(): void
    {
        $site = Site::factory()->create(['cors' => ['origins' => ['*'], 'methods' => ['GET']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setCors')
            ->with($site->username, [], [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Cors::class, ['site' => $site])
            ->call('clear')
            ->call('save')
            ->assertSet('site.cors', null)
            ->assertSee('CORS saved.');
    }

    public function test_add_origin_validates_before_saving(): void
    {
        $site = Site::factory()->create(['cors' => null]);

        Livewire::test(Cors::class, ['site' => $site])
            ->set('newOrigin', 'https://example.com; deny all')
            ->call('addOrigin')
            ->assertSet('origins', [])
            ->assertSee('Invalid origin');
    }

    public function test_add_method_normalizes_to_uppercase(): void
    {
        $site = Site::factory()->create(['cors' => null]);

        Livewire::test(Cors::class, ['site' => $site])
            ->set('newMethod', 'post')
            ->call('addMethod')
            ->assertSet('methods', ['POST']);
    }

    public function test_wildcard_cannot_be_mixed_with_other_origins(): void
    {
        $site = Site::factory()->create(['cors' => null]);

        Livewire::test(Cors::class, ['site' => $site])
            ->set('newOrigin', '*')
            ->call('addOrigin')
            ->set('newOrigin', 'https://example.com')
            ->call('addOrigin')
            ->assertSet('origins', ['*'])
            ->assertSee('This origin is already set.');
    }

    public function test_daemon_failure_keeps_old_rule(): void
    {
        $site = Site::factory()->create(['cors' => ['origins' => ['*'], 'methods' => ['GET']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setCors')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Cors::class, ['site' => $site])
            ->set('origins', ['https://example.com'])
            ->call('save')
            ->assertSet('site.cors', ['origins' => ['*'], 'methods' => ['GET']])
            ->assertSee('Could not save CORS.');
    }

    public function test_remove_origin_and_method(): void
    {
        $site = Site::factory()->create(['cors' => [
            'origins' => ['https://a.com', 'https://b.com'],
            'methods' => ['GET', 'POST'],
        ]]);

        Livewire::test(Cors::class, ['site' => $site])
            ->call('removeOrigin', 0)
            ->assertSet('origins', ['https://b.com'])
            ->call('removeMethod', 0)
            ->assertSet('methods', ['POST']);
    }
}
