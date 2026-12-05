<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Database\PhpmyadminManager;
use App\Models\Site;
use App\Models\User;
use App\Services\DatabaseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class PhpmyadminManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_install_queues_phpmyadmin_install(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = $this->createMock(DatabaseService::class);
        $service->expects($this->once())->method('installPhpMyAdmin')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()));
        $this->app->instance(DatabaseService::class, $service);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(PhpmyadminManager::class, ['site' => $site])
            ->call('installPhpMyAdmin')
            ->assertSet('message', 'phpMyAdmin install has been queued.')
            ->assertSet('error', false)
            ->assertSee('phpMyAdmin install has been queued.')
            ->assertSee('/pma');
    }

    public function test_install_hides_service_errors(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(DatabaseService::class);
        $service->method('installPhpMyAdmin')->willThrowException(new RuntimeException('secret daemon detail'));
        $this->app->instance(DatabaseService::class, $service);

        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(PhpmyadminManager::class, ['site' => $site])
            ->call('installPhpMyAdmin')
            ->assertSet('error', true)
            ->assertSee('Could not queue the phpMyAdmin install.')
            ->assertDontSee('secret daemon detail')
            ->assertSet('isInstalling', false);
    }

    public function test_install_is_denied_without_permission(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(DatabaseService::class);
        $service->expects($this->never())->method('installPhpMyAdmin');
        $this->app->instance(DatabaseService::class, $service);

        $user = User::factory()->create()->assignRole('Customer');
        $this->actingAs($user);

        Livewire::test(PhpmyadminManager::class, ['site' => $site])
            ->call('installPhpMyAdmin')
            ->assertForbidden();
    }
}
