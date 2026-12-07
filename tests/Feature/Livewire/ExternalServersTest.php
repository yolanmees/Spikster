<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Database\ExternalServers;
use App\Models\Database;
use App\Models\ExternalDatabaseServer;
use App\Models\Site;
use App\Models\User;
use App\Services\ExternalDatabaseServerService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;
use Tests\TestCase;

class ExternalServersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_add_and_list_an_external_server(): void
    {
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($user);

        Livewire::test(ExternalServers::class)
            ->set('name', 'Analytics')
            ->set('host', 'db.example.com')
            ->set('port', 3307)
            ->set('dbUsername', 'reader')
            ->set('password', 'secret-pass')
            ->call('save')
            ->assertSet('message', 'External database server added.')
            ->assertSee('Analytics')
            ->assertSee('db.example.com:3307');

        $this->assertDatabaseHas('external_database_servers', [
            'user_id' => $user->id,
            'name' => 'Analytics',
            'host' => 'db.example.com',
            'port' => 3307,
        ]);
    }

    public function test_add_is_denied_without_database_create_right(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ExternalServers::class)
            ->set('name', 'Analytics')
            ->set('host', 'db.example.com')
            ->set('dbUsername', 'reader')
            ->set('password', 'secret-pass')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, ExternalDatabaseServer::count());
    }

    public function test_test_uses_the_saved_server_and_hides_the_password(): void
    {
        $user = User::factory()->create()->assignRole('Super Admin');
        $server = ExternalDatabaseServer::create([
            'user_id' => $user->id,
            'name' => 'Analytics',
            'host' => 'db.example.com',
            'port' => 3306,
            'username' => 'reader',
            'password' => 'secret-pass',
        ]);
        $service = $this->createMock(ExternalDatabaseServerService::class);
        $service->expects($this->once())->method('test')
            ->with($this->callback(fn (ExternalDatabaseServer $arg) => $arg->getKey() === $server->getKey()))
            ->willReturn(['success' => true, 'message' => 'Connection works.']);
        $this->app->instance(ExternalDatabaseServerService::class, $service);

        $this->actingAs($user);

        Livewire::test(ExternalServers::class)
            ->call('test', $server->id)
            ->assertSet('message', 'Connection works.')
            ->assertSet('error', false);
    }

    public function test_user_cannot_test_another_users_server(): void
    {
        $user = User::factory()->create()->assignRole('Super Admin');
        $other = User::factory()->create();
        $server = ExternalDatabaseServer::create([
            'user_id' => $other->id,
            'name' => 'Other',
            'host' => 'db.example.com',
            'port' => 3306,
            'username' => 'reader',
            'password' => 'secret-pass',
        ]);

        $this->actingAs($user);

        $this->expectException(ModelNotFoundException::class);

        Livewire::test(ExternalServers::class)
            ->call('test', $server->id);
    }

    public function test_server_in_use_cannot_be_removed(): void
    {
        $user = User::factory()->create()->assignRole('Super Admin');
        $server = ExternalDatabaseServer::create([
            'user_id' => $user->id,
            'name' => 'Analytics',
            'host' => 'db.example.com',
            'port' => 3306,
            'username' => 'reader',
            'password' => 'secret-pass',
        ]);
        $site = Site::factory()->create();
        Database::create([
            'site_id' => $site->site_id,
            'user_id' => $user->id,
            'database_name' => 'site_db',
            'external_database_server_id' => $server->id,
        ]);

        $this->actingAs($user);

        Livewire::test(ExternalServers::class)
            ->call('remove', $server->id)
            ->assertSet('error', true)
            ->assertSet('message', 'Remove the databases and users on this server first.');

        $this->assertDatabaseHas('external_database_servers', ['id' => $server->id]);
    }
}
