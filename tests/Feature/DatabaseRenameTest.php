<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Site;
use App\Models\User;
use App\Services\DatabaseRenameService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseRenameTest extends TestCase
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

    public function test_database_page_offers_the_rename_form(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $this->database($site, $user);

        $this->actingAs($user)
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee(route('site.database.rename', $site->site_id))
            ->assertSee('Rename database');
    }

    public function test_rename_updates_the_database_and_redirects(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake();
        $this->mock(DatabaseRenameService::class)
            ->shouldReceive('rename')->once()
            ->with($this->callback(fn ($arg): bool => $arg instanceof Database && $arg->getKey() === $database->getKey()), 'site_db_new')
            ->andReturn(['success' => true, 'message' => 'Database renamed into site_db_new.']);

        $this->actingAs($user)
            ->post(route('site.database.rename', $site->site_id), [
                'database_id' => $database->id,
                'database_name' => 'site_db_new',
            ])
            ->assertRedirect(route('site.database', $site->site_id))
            ->assertSessionHas('success', 'Database renamed into site_db_new.');
    }

    public function test_rename_rejects_a_database_from_another_site(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $otherSite = Site::factory()->create();
        $database = $this->database($otherSite, $user, 'other_db');
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.rename', $site->site_id), [
                'database_id' => $database->id,
                'database_name' => 'site_db_new',
            ])
            ->assertNotFound();

        Process::assertNothingRan();
    }

    public function test_rename_requires_database_permission(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.rename', $site->site_id), [
                'database_id' => $database->id,
                'database_name' => 'site_db_new',
            ])
            ->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_rename_validates_the_new_name(): void
    {
        $user = $this->admin();
        $site = Site::factory()->create();
        $database = $this->database($site, $user);
        Process::fake();

        $this->actingAs($user)
            ->post(route('site.database.rename', $site->site_id), [
                'database_id' => $database->id,
                'database_name' => 'bad-name',
            ])
            ->assertSessionHasErrors('database_name');

        Process::assertNothingRan();
    }
}
