<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseInfoTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    private function fakeInfo(): void
    {
        DB::shouldReceive('select')
            ->with(\Mockery::on(fn ($sql) => str_contains($sql, 'DEFAULT_CHARACTER_SET_NAME')), \Mockery::any())
            ->andReturn([(object) [
                'db_name' => 'site_db',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'size_bytes' => 2097152,
                'table_count' => 3,
            ]]);
    }

    public function test_database_page_shows_charset_and_size(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db',
        ]);

        $this->fakeInfo();

        $this->actingAs($user)
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee('Charset')
            ->assertSee('utf8mb4')
            ->assertSee('utf8mb4_unicode_ci')
            ->assertSee('2.0 MB')
            ->assertSee('3 tables');
    }

    public function test_database_page_shows_unknown_when_metadata_is_missing(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db',
        ]);

        DB::shouldReceive('select')->andThrow(new \RuntimeException('no access'));

        $this->actingAs($user)
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee('Unknown');
    }

    public function test_metrics_api_returns_charset_and_size(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db',
        ]);

        $this->fakeInfo();
        DB::shouldReceive('select')->with('SHOW PROCESSLIST')->andReturn([]);

        $this->actingAs($user)
            ->getJson('/api/sites/'.$site->site_id.'/databases/metrics')
            ->assertOk()
            ->assertJsonPath('0.database', 'site_db')
            ->assertJsonPath('0.charset', 'utf8mb4')
            ->assertJsonPath('0.collation', 'utf8mb4_unicode_ci')
            ->assertJsonPath('0.size_bytes', 2097152)
            ->assertJsonPath('0.size_mb', 2)
            ->assertJsonPath('0.table_count', 3);
    }
}
