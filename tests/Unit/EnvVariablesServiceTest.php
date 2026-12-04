<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\EnvVariablesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnvVariablesServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_writes_encrypted_variables_and_audits_the_change(): void
    {
        $site = Site::factory()->create(['basepath' => '/public']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setEnvVariables')
            ->with($site->username, '/public', $this->callback(function (string $json): bool {
                return json_decode($json, true) === [
                    ['key' => 'APP_ENV', 'value' => 'production'],
                    ['key' => 'API_TOKEN', 'value' => 'topsecret'],
                ];
            }))
            ->willReturn(true);

        $service = new EnvVariablesService($daemon);

        $this->assertTrue($service->sync($site, [
            ['key' => 'APP_ENV', 'value' => 'production', 'secret' => false],
            ['key' => 'API_TOKEN', 'value' => 'topsecret', 'secret' => true],
        ]));

        $this->assertSame('production', $site->envVariables()->where('key', 'APP_ENV')->firstOrFail()->value);
        $this->assertFalse((bool) $site->envVariables()->where('key', 'APP_ENV')->firstOrFail()->secret);
        $this->assertTrue((bool) $site->envVariables()->where('key', 'API_TOKEN')->firstOrFail()->secret);

        $stored = DB::table('site_env_variables')->where('key', 'API_TOKEN')->value('value');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('topsecret', $stored);

        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => Site::class,
            'auditable_id' => $site->id,
            'description' => 'Site environment variables saved (2)',
        ]);
    }

    public function test_sync_replaces_the_full_set(): void
    {
        $site = Site::factory()->create();
        $site->envVariables()->create([
            'key' => 'OLD_KEY',
            'value' => 'old',
            'secret' => false,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setEnvVariables')
            ->with($site->username, '/public', $this->callback(function (string $json): bool {
                return json_decode($json, true) === [['key' => 'NEW_KEY', 'value' => 'new']];
            }))
            ->willReturn(true);

        $service = new EnvVariablesService($daemon);

        $this->assertTrue($service->sync($site, [
            ['key' => 'NEW_KEY', 'value' => 'new', 'secret' => false],
        ]));
        $this->assertSame(1, $site->envVariables()->count());
        $this->assertNotNull($site->envVariables()->where('key', 'NEW_KEY')->first());
    }

    public function test_invalid_name_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setEnvVariables');

        $service = new EnvVariablesService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid variable name');

        $service->sync($site, [['key' => 'API; rm -rf /', 'value' => 'x', 'secret' => true]]);
    }

    public function test_duplicate_name_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setEnvVariables');

        $service = new EnvVariablesService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate variable name');

        $service->sync($site, [
            ['key' => 'APP_ENV', 'value' => 'a', 'secret' => true],
            ['key' => 'APP_ENV', 'value' => 'b', 'secret' => true],
        ]);
    }

    public function test_value_with_newline_is_rejected_before_daemon_call(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setEnvVariables');

        $service = new EnvVariablesService($daemon);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid variable value');

        $service->sync($site, [['key' => 'APP_ENV', 'value' => "one\ntwo", 'secret' => true]]);
    }

    public function test_daemon_rejection_keeps_stored_variables(): void
    {
        $site = Site::factory()->create();
        $site->envVariables()->create(['key' => 'APP_ENV', 'value' => 'production', 'secret' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setEnvVariables')->willReturn(false);

        $service = new EnvVariablesService($daemon);

        $this->assertFalse($service->sync($site, [
            ['key' => 'API_TOKEN', 'value' => 'new', 'secret' => true],
        ]));
        $this->assertSame(1, $site->envVariables()->count());
        $this->assertSame('production', $site->envVariables()->firstOrFail()->value);
    }

    public function test_daemon_exception_keeps_stored_variables(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setEnvVariables')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new EnvVariablesService($daemon);

        $this->assertFalse($service->sync($site, [
            ['key' => 'API_TOKEN', 'value' => 'new', 'secret' => true],
        ]));
        $this->assertSame(0, $site->envVariables()->count());
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setEnvVariables');

        $service = new EnvVariablesService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->sync($site, [['key' => 'APP_ENV', 'value' => 'production', 'secret' => true]]);
    }
}
