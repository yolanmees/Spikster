<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Site;
use App\Models\User;
use App\Services\DatabaseMaintenanceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseMaintenanceTest extends TestCase
{
    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    private function database(Site $site, string $name = 'site_db'): Database
    {
        return Database::create([
            'site_id' => $site->site_id,
            'user_id' => User::factory()->create()->id,
            'database_name' => $name,
        ]);
    }

    public function test_overview_shows_slow_queries_and_table_actions(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $this->database($site);

        $maintenance = $this->createMock(DatabaseMaintenanceService::class);
        $maintenance->method('tables')->willReturn(['posts']);
        $maintenance->method('slowQueries')->willReturn([
            'available' => true,
            'queries' => [[
                'query' => 'SELECT * FROM slow_table',
                'calls' => 9,
                'total_ms' => 12.3,
            ]],
        ]);
        $this->app->instance(DatabaseMaintenanceService::class, $maintenance);

        $this->actingAs($user)
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee('Slow queries and table health')
            ->assertSee('SELECT * FROM slow_table')
            ->assertSee('posts')
            ->assertSee('Check')
            ->assertSee('Optimize')
            ->assertSee('Repair');
    }

    public function test_maintenance_runs_a_table_action_and_reports_success(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake(['*CHECK TABLE*' => Process::result(output: 'ok')]);

        $this->actingAs($user)
            ->post(route('site.database.maintenance', $site->site_id), [
                'database_id' => $database->id,
                'table' => 'posts',
                'operation' => 'check',
            ])
            ->assertRedirect(route('site.database', $site->site_id))
            ->assertSessionHas('success', 'Check finished for posts.');

        Process::assertRan(fn ($process): bool => is_array($process->command)
            && in_array('--execute=CHECK TABLE `posts`', $process->command, true));
    }

    public function test_maintenance_refuses_a_database_from_another_site(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $otherSite = Site::factory()->create();
        $database = $this->database($otherSite, 'other_db');
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.maintenance', $site->site_id), [
                'database_id' => $database->id,
                'table' => 'posts',
                'operation' => 'check',
            ])
            ->assertNotFound();

        Process::assertNothingRan();
    }

    public function test_maintenance_requires_database_permission(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.maintenance', $site->site_id), [
                'database_id' => $database->id,
                'table' => 'posts',
                'operation' => 'check',
            ])
            ->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_maintenance_rejects_an_unknown_operation(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.maintenance', $site->site_id), [
                'database_id' => $database->id,
                'table' => 'posts',
                'operation' => 'drop',
            ])
            ->assertSessionHasErrors('operation');

        Process::assertNothingRan();
    }

    public function test_maintenance_reports_a_failed_mysql_run(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site);
        Process::fake(['*' => Process::result(exitCode: 1)]);

        $this->actingAs($user)
            ->post(route('site.database.maintenance', $site->site_id), [
                'database_id' => $database->id,
                'table' => 'posts',
                'operation' => 'optimize',
            ])
            ->assertSessionHas('failed', 'Optimize failed for posts.');
    }
}
