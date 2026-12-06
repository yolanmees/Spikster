<?php

namespace Tests\Unit;

use App\Models\ExternalDatabaseServer;
use App\Models\User;
use App\Services\ExternalDatabaseServerService;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Mockery;
use PDO;
use Tests\TestCase;

class ExternalDatabaseOperationsTest extends TestCase
{
    private function server(): ExternalDatabaseServer
    {
        $user = User::factory()->create();

        return ExternalDatabaseServer::create([
            'user_id' => $user->id,
            'name' => 'Analytics',
            'host' => 'db.example.com',
            'port' => 3307,
            'username' => 'admin',
            'password' => 'secret-pass',
        ]);
    }

    public function test_create_database_runs_sql_on_the_saved_server(): void
    {
        $server = $this->server();
        $connection = Mockery::mock(Connection::class);
        DB::shouldReceive('purge')->once()->with('spikster_external_'.$server->id);
        DB::shouldReceive('connection')->once()->with('spikster_external_'.$server->id)->andReturn($connection);
        $connection->shouldReceive('statement')->once()
            ->with('CREATE DATABASE IF NOT EXISTS `site_db`')->andReturnTrue();

        $result = (new ExternalDatabaseServerService)->createDatabase($server, 'site_db');

        $this->assertTrue($result['success']);
    }

    public function test_create_user_quotes_the_password_and_uses_a_remote_user(): void
    {
        $server = $this->server();
        $connection = Mockery::mock(Connection::class);
        DB::shouldReceive('purge')->once()->with('spikster_external_'.$server->id);
        DB::shouldReceive('connection')->once()->with('spikster_external_'.$server->id)->andReturn($connection);
        $connection->shouldReceive('getPdo')->once()->andReturn(new PDO('sqlite::memory:'));
        $connection->shouldReceive('statement')->once()
            ->with("CREATE USER IF NOT EXISTS 'site_user'@'%' IDENTIFIED BY 'p''ass'")->andReturnTrue();
        $connection->shouldReceive('statement')->once()->with('FLUSH PRIVILEGES')->andReturnTrue();

        $result = (new ExternalDatabaseServerService)->createUser($server, 'site_user', "p'ass");

        $this->assertTrue($result['success']);
    }

    public function test_replacing_rights_revokes_old_rights_before_the_new_grant(): void
    {
        $server = $this->server();
        $connection = Mockery::mock(Connection::class);
        DB::shouldReceive('purge')->once()->with('spikster_external_'.$server->id);
        DB::shouldReceive('connection')->once()->with('spikster_external_'.$server->id)->andReturn($connection);
        $connection->shouldReceive('statement')->once()
            ->with("REVOKE ALL PRIVILEGES ON `site_db`.* FROM 'site_user'@'%'")->andReturnTrue();
        $connection->shouldReceive('statement')->once()
            ->with("GRANT SELECT ON `site_db`.* TO 'site_user'@'%'")->andReturnTrue();
        $connection->shouldReceive('statement')->once()->with('FLUSH PRIVILEGES')->andReturnTrue();

        $result = (new ExternalDatabaseServerService)->replacePrivileges($server, 'site_db', 'site_user', 'read');

        $this->assertTrue($result['success']);
    }

    public function test_rejected_sql_never_reaches_the_server(): void
    {
        $server = $this->server();
        DB::shouldReceive('purge')->never();
        DB::shouldReceive('connection')->never();

        $service = new ExternalDatabaseServerService;

        $this->assertFalse($service->createDatabase($server, 'bad; DROP DATABASE mysql')['success']);
        $this->assertFalse($service->createUser($server, 'bad user', 'secret')['success']);
        $this->assertFalse($service->grantPrivileges($server, 'site_db', 'site_user', 'root')['success']);
    }
}
