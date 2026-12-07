<?php

namespace Tests\Unit;

use App\Models\ExternalDatabaseServer;
use App\Models\User;
use App\Services\ExternalDatabaseServerService;
use Tests\TestCase;

class ExternalDatabaseServerServiceTest extends TestCase
{
    public function test_create_saves_a_server_with_an_encrypted_password(): void
    {
        $user = User::factory()->create();
        $service = new ExternalDatabaseServerService;

        $result = $service->create($user->id, 'Analytics', 'db.example.com', 3307, 'reader', 'secret-pass');

        $this->assertTrue($result['success']);
        $server = ExternalDatabaseServer::firstOrFail();
        $this->assertSame('db.example.com', $server->host);
        $this->assertSame(3307, $server->port);
        $this->assertSame('secret-pass', $server->password);
        $this->assertNotSame('secret-pass', $server->getRawOriginal('password'));
    }

    public function test_create_rejects_hosts_with_a_scheme_or_shell_syntax(): void
    {
        $user = User::factory()->create();
        $service = new ExternalDatabaseServerService;

        foreach (['https://example.com', 'db.example.com/path', 'db; rm -rf /', ''] as $host) {
            $result = $service->create($user->id, 'Bad host', $host, 3306, 'reader', 'secret-pass');
            $this->assertFalse($result['success'], $host);
        }

        $this->assertSame(0, ExternalDatabaseServer::count());
    }

    public function test_create_rejects_a_port_out_of_range(): void
    {
        $user = User::factory()->create();
        $service = new ExternalDatabaseServerService;

        $this->assertFalse($service->create($user->id, 'Bad port', 'db.example.com', 70000, 'reader', 'secret-pass')['success']);
        $this->assertSame(0, ExternalDatabaseServer::count());
    }
}
