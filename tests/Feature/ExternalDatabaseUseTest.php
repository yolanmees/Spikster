<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\DatabaseUserLink;
use App\Models\ExternalDatabaseServer;
use App\Models\Site;
use App\Models\User;
use App\Services\ExternalDatabaseServerService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class ExternalDatabaseUseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->actingAs($user);

        return $user;
    }

    private function server(User $user): ExternalDatabaseServer
    {
        return ExternalDatabaseServer::create([
            'user_id' => $user->id,
            'name' => 'Analytics',
            'host' => 'db.example.com',
            'port' => 3307,
            'username' => 'admin',
            'password' => 'secret-pass',
        ]);
    }

    public function test_database_is_created_on_the_chosen_external_server(): void
    {
        $user = $this->admin();
        $server = $this->server($user);
        $site = Site::factory()->create();
        $external = $this->mock(ExternalDatabaseServerService::class);
        $external->shouldReceive('createDatabase')->once()
            ->with($this->callback(fn (ExternalDatabaseServer $arg) => $arg->id === $server->id), 'site_db')
            ->andReturn(['success' => true, 'message' => 'Database created on the external server.']);

        $this->post(route('site.database.create.database', $site->site_id), [
            'database_name' => 'site_db',
            'external_server_id' => $server->id,
        ])->assertRedirect()->assertSessionHas('success', 'Database created.');

        $this->assertDatabaseHas('databases', [
            'database_name' => 'site_db',
            'site_id' => $site->site_id,
            'external_database_server_id' => $server->id,
        ]);
    }

    public function test_user_is_created_on_the_chosen_external_server(): void
    {
        $user = $this->admin();
        $server = $this->server($user);
        $site = Site::factory()->create();
        $external = $this->mock(ExternalDatabaseServerService::class);
        $external->shouldReceive('createUser')->once()
            ->with($this->callback(fn (ExternalDatabaseServer $arg) => $arg->id === $server->id), 'site_user', 'secret-pass')
            ->andReturn(['success' => true, 'message' => 'User added on the external server.']);

        $this->post(route('site.database.create.user', $site->site_id), [
            'username' => 'site_user',
            'password' => 'secret-pass',
            'external_server_id' => $server->id,
        ])->assertRedirect()->assertSessionHas('success', 'User added.');

        $created = DatabaseUser::firstOrFail();
        $this->assertSame($server->id, $created->external_database_server_id);
        $this->assertTrue(Hash::check('secret-pass', $created->password));
    }

    public function test_another_users_server_cannot_be_used(): void
    {
        $this->admin();
        $other = User::factory()->create();
        $server = $this->server($other);
        $site = Site::factory()->create();
        $external = $this->mock(ExternalDatabaseServerService::class);
        $external->shouldNotReceive('createDatabase');

        $this->post(route('site.database.create.database', $site->site_id), [
            'database_name' => 'site_db',
            'external_server_id' => $server->id,
        ])->assertRedirect()->assertSessionHas('failed', 'External database server not found.');

        $this->assertSame(0, Database::count());
    }

    public function test_external_database_and_user_can_be_linked_with_rights(): void
    {
        $user = $this->admin();
        $server = $this->server($user);
        $site = Site::factory()->create();
        $database = Database::create([
            'site_id' => $site->site_id, 'user_id' => $user->id,
            'database_name' => 'site_db', 'external_database_server_id' => $server->id,
        ]);
        $dbUser = DatabaseUser::create([
            'site_id' => $site->site_id, 'user_id' => $user->id,
            'username' => 'site_user', 'password' => 'secret-pass',
            'external_database_server_id' => $server->id,
        ]);
        $external = $this->mock(ExternalDatabaseServerService::class);
        $external->shouldReceive('grantPrivileges')->once()
            ->with($this->callback(fn (ExternalDatabaseServer $arg) => $arg->id === $server->id), 'site_db', 'site_user', 'read')
            ->andReturn(['success' => true, 'message' => 'Database user rights granted on the external server.']);
        Process::fake();

        $this->post(route('site.database.create.link', $site->site_id), [
            'username' => $dbUser->id,
            'database' => $database->id,
            'privileges' => 'read',
        ])->assertRedirect()->assertSessionHas('success', 'Linked.');

        $this->assertSame('read', DatabaseUserLink::firstOrFail()->privileges);
        Process::assertNothingRan();
    }

    public function test_local_database_cannot_be_linked_to_an_external_user(): void
    {
        $user = $this->admin();
        $server = $this->server($user);
        $site = Site::factory()->create();
        $database = Database::create([
            'site_id' => $site->site_id, 'user_id' => $user->id, 'database_name' => 'site_db',
        ]);
        $dbUser = DatabaseUser::create([
            'site_id' => $site->site_id, 'user_id' => $user->id,
            'username' => 'site_user', 'password' => 'secret-pass',
            'external_database_server_id' => $server->id,
        ]);
        Process::fake();

        $this->post(route('site.database.create.link', $site->site_id), [
            'username' => $dbUser->id,
            'database' => $database->id,
        ])->assertRedirect()->assertSessionHas('failed', 'User and database are on different servers.');

        $this->assertSame(0, DatabaseUserLink::count());
        Process::assertNothingRan();
    }

    public function test_rights_on_an_external_database_change_on_the_external_server(): void
    {
        $user = $this->admin();
        $server = $this->server($user);
        $site = Site::factory()->create();
        $database = Database::create([
            'site_id' => $site->site_id, 'user_id' => $user->id,
            'database_name' => 'site_db', 'external_database_server_id' => $server->id,
        ]);
        $dbUser = DatabaseUser::create([
            'site_id' => $site->site_id, 'user_id' => $user->id,
            'username' => 'site_user', 'password' => 'secret-pass',
            'external_database_server_id' => $server->id,
        ]);
        $link = DatabaseUserLink::create([
            'database_id' => $database->id, 'database_user_id' => $dbUser->id, 'privileges' => 'all',
        ]);
        $external = $this->mock(ExternalDatabaseServerService::class);
        $external->shouldReceive('replacePrivileges')->once()
            ->with($this->callback(fn (ExternalDatabaseServer $arg) => $arg->id === $server->id), 'site_db', 'site_user', 'write')
            ->andReturn(['success' => true, 'message' => 'Database user rights updated on the external server.']);
        Process::fake();

        $this->post(route('site.database.link.privileges', $site->site_id), [
            'link_id' => $link->id,
            'privileges' => 'write',
        ])->assertRedirect()->assertSessionHas('success', 'Database user rights updated on the external server.');

        $this->assertSame('write', $link->fresh()->privileges);
        Process::assertNothingRan();
    }

    public function test_external_database_is_dropped_on_its_server(): void
    {
        $user = $this->admin();
        $server = $this->server($user);
        $site = Site::factory()->create();
        $database = Database::create([
            'site_id' => $site->site_id, 'user_id' => $user->id,
            'database_name' => 'site_db', 'external_database_server_id' => $server->id,
        ]);
        $external = $this->mock(ExternalDatabaseServerService::class);
        $external->shouldReceive('dropDatabase')->once()
            ->with($this->callback(fn (ExternalDatabaseServer $arg) => $arg->id === $server->id), 'site_db')
            ->andReturn(['success' => true, 'message' => 'Database deleted on the external server.']);

        $this->delete(route('site.database.delete.database', $site->site_id), [
            'database_id' => $database->id,
        ])->assertRedirect()->assertSessionHas('success', 'Database deleted.');

        $this->assertDatabaseMissing('databases', ['id' => $database->id]);
    }

    public function test_database_page_shows_the_external_server_and_selector(): void
    {
        $user = $this->admin();
        $server = $this->server($user);
        $site = Site::factory()->create();
        Database::create([
            'site_id' => $site->site_id, 'user_id' => $user->id,
            'database_name' => 'site_db', 'external_database_server_id' => $server->id,
        ]);

        $this->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee('db.example.com:3307')
            ->assertSee('name="external_server_id"', false);
    }
}
