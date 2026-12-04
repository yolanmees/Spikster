<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\EnvVariables;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EnvVariablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_saves_secret_as_encrypted_and_hides_the_value(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setEnvVariables')
            ->with($site->username, '/public', $this->callback(function (string $json): bool {
                return json_decode($json, true) === [['key' => 'API_TOKEN', 'value' => 'topsecret']];
            }))
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(EnvVariables::class, ['siteId' => $site->site_id])
            ->set('variableKey', 'API_TOKEN')
            ->set('variableValue', 'topsecret')
            ->call('add')
            ->assertSee('Environment variables saved.')
            ->assertSee('API_TOKEN')
            ->assertSee('Hidden secret')
            ->assertDontSee('topsecret')
            ->assertSet('variableKey', '');

        $variable = $site->envVariables()->firstOrFail();
        $this->assertSame('API_TOKEN', $variable->key);
        $this->assertTrue((bool) $variable->secret);
        $this->assertSame('topsecret', $variable->value);
    }

    public function test_add_shows_a_plain_value_when_secret_is_off(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setEnvVariables')->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(EnvVariables::class, ['siteId' => $site->site_id])
            ->set('variableKey', 'APP_ENV')
            ->set('variableValue', 'production')
            ->set('secret', false)
            ->call('add')
            ->assertSee('production')
            ->assertDontSee('Hidden secret');

        $this->assertFalse((bool) $site->envVariables()->firstOrFail()->secret);
    }

    public function test_invalid_name_shows_a_message_and_saves_nothing(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setEnvVariables');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(EnvVariables::class, ['siteId' => $site->site_id])
            ->set('variableKey', 'bad-key')
            ->set('variableValue', 'x')
            ->call('add')
            ->assertSee('Invalid variable name');

        $this->assertSame(0, $site->envVariables()->count());
    }

    public function test_remove_sends_the_remaining_variables_to_the_daemon(): void
    {
        $site = Site::factory()->create();
        $site->envVariables()->create(['key' => 'API_TOKEN', 'value' => 'token', 'secret' => true]);
        $site->envVariables()->create(['key' => 'APP_ENV', 'value' => 'production', 'secret' => false]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setEnvVariables')
            ->with($site->username, '/public', $this->callback(function (string $json): bool {
                return json_decode($json, true) === [['key' => 'API_TOKEN', 'value' => 'token']];
            }))
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(EnvVariables::class, ['siteId' => $site->site_id])
            ->call('remove', 'APP_ENV')
            ->assertSee('Environment variables saved.')
            ->assertDontSee('production');

        $this->assertSame(1, $site->envVariables()->count());
        $this->assertNotNull($site->envVariables()->where('key', 'API_TOKEN')->first());
    }

    public function test_remove_keeps_the_variable_when_the_daemon_fails(): void
    {
        $site = Site::factory()->create();
        $site->envVariables()->create(['key' => 'API_TOKEN', 'value' => 'token', 'secret' => true]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setEnvVariables')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(EnvVariables::class, ['siteId' => $site->site_id])
            ->call('remove', 'API_TOKEN')
            ->assertSee('Could not save.');

        $this->assertSame(1, $site->envVariables()->count());
    }
}
