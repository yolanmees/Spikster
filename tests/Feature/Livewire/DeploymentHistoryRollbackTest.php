<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\DeploymentHistory;
use App\Models\Site;
use App\Models\User;
use App\Services\ZeroDowntimeReleaseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\TestCase;

class DeploymentHistoryRollbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_panel_can_roll_back_the_previous_release(): void
    {
        $site = Site::factory()->withRepository()->create();
        $releaseDir = '/home/'.$site->username.'/releases/release-20261205-110000.000000000';
        $called = false;

        $service = $this->createMock(ZeroDowntimeReleaseService::class);
        $service->expects($this->once())->method('rollback')->with(
            $this->callback(fn ($arg): bool => $arg instanceof Site && $arg->site_id === $site->site_id)
        )->willReturnCallback(function () use (&$called, $releaseDir): array {
            $called = true;

            return [
                'success' => true,
                'release_dir' => $releaseDir,
                'deployment' => null,
                'message' => 'Release rolled back.',
            ];
        });
        $this->app->instance(ZeroDowntimeReleaseService::class, $service);

        $admin = User::factory()->create()->assignRole('Super Admin');

        Livewire::actingAs($admin)
            ->test(DeploymentHistory::class, ['siteId' => $site->site_id])
            ->assertSee('Rollback release')
            ->call('rollbackRelease')
            ->assertDispatched('notify');

        $this->assertTrue($called);
    }
}
