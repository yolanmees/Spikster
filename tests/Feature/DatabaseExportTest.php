<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseExportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    public function test_export_downloads_a_sql_dump_for_a_site_database(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db',
        ]);

        Process::fake(['*' => Process::result(output: 'CREATE TABLE demo;')]);

        $response = $this->actingAs($user)
            ->post(route('site.database.export', $site->site_id), ['database_id' => $database->id]);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/sql');
        $this->assertStringContainsString(
            'attachment; filename="site_db.sql"',
            (string) $response->headers->get('Content-Disposition')
        );
        $this->assertStringContainsString('CREATE TABLE demo;', $response->getContent());
    }

    public function test_database_page_offers_the_export_button(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db',
        ]);

        $this->actingAs($user)
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee(route('site.database.export', $site->site_id))
            ->assertSee('Export SQL');
    }

    public function test_export_rejects_a_database_from_another_site(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $otherSite = Site::factory()->create();
        $database = Database::create([
            'site_id' => $otherSite->site_id,
            'user_id' => $user->id,
            'database_name' => 'other_db',
        ]);

        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.export', $site->site_id), ['database_id' => $database->id])
            ->assertNotFound();

        Process::assertNothingRan();
    }

    public function test_export_requires_database_permission(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $database = Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db',
        ]);

        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.export', $site->site_id), ['database_id' => $database->id])
            ->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_export_reports_a_failed_dump(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db',
        ]);

        Process::fake(['*' => Process::result(errorOutput: 'access denied', exitCode: 1)]);

        $this->actingAs($user)
            ->post(route('site.database.export', $site->site_id), ['database_id' => $database->id])
            ->assertRedirect()
            ->assertSessionHas('failed', 'Database export failed.');
    }
}
