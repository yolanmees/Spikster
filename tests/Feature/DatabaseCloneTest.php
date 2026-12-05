<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Site;
use App\Models\User;
use App\Services\DatabaseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseCloneTest extends TestCase
{
    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    private function database(Site $site, User $user, string $name = 'site_db'): Database
    {
        return Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => $name,
        ]);
    }

    private function processes(): void
    {
        Process::fake([
            '*SHOW DATABASES*' => Process::result(output: "information_schema\nsite_db\n"),
            '*mysqldump*' => Process::result(output: 'CREATE TABLE `posts` (id int);'),
            '*SHOW TABLES*' => Process::result(output: ''),
            '*' => Process::result(output: ''),
        ]);
    }

    public function test_database_page_offers_the_clone_form(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $this->database($site, $user);

        $this->actingAs($user)
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee(route('site.database.clone', $site->site_id))
            ->assertSee('Clone database');
    }

    public function test_clone_creates_the_target_database_and_redirects(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $source = $this->database($site, $user);
        $this->processes();

        $target = new Database([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db_copy',
        ]);
        $this->mock(DatabaseService::class)
            ->shouldReceive('createDatabase')->once()->with('site_db_copy', $site->site_id)
            ->andReturn(['success' => true, 'message' => 'Database created.', 'database' => $target]);

        $this->actingAs($user)
            ->post(route('site.database.clone', $site->site_id), [
                'database_id' => $source->id,
                'database_name' => 'site_db_copy',
            ])
            ->assertRedirect(route('site.database', $site->site_id))
            ->assertSessionHas('success', 'Database cloned into site_db_copy.');

        Process::assertRan(fn ($process): bool => is_array($process->command)
            && in_array('mysql', $process->command, true)
            && in_array('site_db_copy', $process->command, true)
            && trim((string) $process->input) === 'CREATE TABLE `posts` (id int);');
    }

    public function test_clone_rejects_a_database_from_another_site(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $otherSite = Site::factory()->create();
        $source = $this->database($otherSite, $user, 'other_db');
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.clone', $site->site_id), [
                'database_id' => $source->id,
                'database_name' => 'site_db_copy',
            ])
            ->assertNotFound();

        Process::assertNothingRan();
    }

    public function test_clone_requires_database_permission(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $source = $this->database($site, $user);
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.clone', $site->site_id), [
                'database_id' => $source->id,
                'database_name' => 'site_db_copy',
            ])
            ->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_clone_rejects_a_name_used_by_this_site(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $source = $this->database($site, $user);
        $this->database($site, $user, 'taken_db');
        $this->processes();
        $this->mock(DatabaseService::class)->shouldNotReceive('createDatabase');

        $this->actingAs($user)
            ->post(route('site.database.clone', $site->site_id), [
                'database_id' => $source->id,
                'database_name' => 'taken_db',
            ])
            ->assertSessionHas('failed', 'That database already exists.');
    }

    public function test_clone_validates_the_target_name(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $source = $this->database($site, $user);
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.clone', $site->site_id), [
                'database_id' => $source->id,
                'database_name' => 'bad-name',
            ])
            ->assertSessionHasErrors('database_name');

        Process::assertNothingRan();
    }

    public function test_failed_dump_keeps_the_database_list_unchanged(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $source = $this->database($site, $user);
        Process::fake([
            '*SHOW DATABASES*' => Process::result(output: ''),
            '*' => Process::result(output: 'access denied', exitCode: 1),
        ]);
        $this->mock(DatabaseService::class)->shouldNotReceive('createDatabase');

        $this->actingAs($user)
            ->post(route('site.database.clone', $site->site_id), [
                'database_id' => $source->id,
                'database_name' => 'site_db_copy',
            ])
            ->assertSessionHas('failed', 'Database export failed.');

        $this->assertSame(1, Database::where('site_id', $site->site_id)->count());
    }
}
