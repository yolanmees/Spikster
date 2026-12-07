<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\ConfigFileService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiConfigFilesTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->base = sys_get_temp_dir().'/spikster-cf-api-'.Str::random(8);
        $this->app->instance(ConfigFileService::class, new ConfigFileService($this->base));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->base);

        parent::tearDown();
    }

    public function test_show_returns_the_file_content(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->base.'/webuser/web/public/.htaccess';
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, 'deny from all');

        $this->getJson("/api/sites/{$site->site_id}/config-files/.htaccess", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('file', '.htaccess')
            ->assertJsonPath('content', 'deny from all');
    }

    public function test_update_saves_the_file(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->putJson("/api/sites/{$site->site_id}/config-files/web.config", [
            'content' => '<configuration />',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Config file saved.')
            ->assertJsonPath('file', 'web.config')
            ->assertJsonPath('content', '<configuration />');

        $this->assertSame(
            '<configuration />',
            file_get_contents($this->base.'/webuser/web/public/web.config')
        );
    }

    public function test_update_can_clear_a_file(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->putJson("/api/sites/{$site->site_id}/config-files/.htaccess", [
            'content' => '',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('', file_get_contents($this->base.'/webuser/web/public/.htaccess'));
    }

    public function test_update_rejects_an_unknown_file(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->putJson("/api/sites/{$site->site_id}/config-files/nginx.conf", [
            'content' => 'server {}',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Only .htaccess and web.config can be edited here');
    }

    public function test_update_rejects_content_that_is_too_large(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->putJson("/api/sites/{$site->site_id}/config-files/.htaccess", [
            'content' => str_repeat('a', ConfigFileService::MAX_BYTES + 1),
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertFileDoesNotExist($this->base.'/webuser/web/public/.htaccess');
    }

    public function test_restore_puts_back_the_saved_config_file(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->base.'/webuser/web/public/.htaccess';
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, 'deny from all');

        $this->putJson("/api/sites/{$site->site_id}/config-files/.htaccess", [
            'content' => 'allow from all',
        ], $this->headers)->assertOk();

        $this->postJson("/api/sites/{$site->site_id}/config-files/.htaccess/restore", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Config file restored.')
            ->assertJsonPath('content', 'deny from all');

        $this->assertSame('deny from all', file_get_contents($path));
        $this->assertSame('allow from all', file_get_contents($path.'.spikster-backup'));
    }

    public function test_restore_without_a_saved_version_returns_422(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->postJson("/api/sites/{$site->site_id}/config-files/.htaccess/restore", [], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'No saved version of this config file.');
    }

    public function test_show_reports_when_a_saved_version_exists(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->base.'/webuser/web/public/.htaccess';
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, 'old rules');

        app(ConfigFileService::class)->write($site, '.htaccess', 'new rules');

        $this->getJson("/api/sites/{$site->site_id}/config-files/.htaccess", $this->headers)
            ->assertOk()
            ->assertJsonPath('has_backup', true);
    }

    private function removeTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $full = $dir.'/'.$entry;
            if (is_dir($full)) {
                $this->removeTree($full);
            } else {
                @unlink($full);
            }
        }

        @rmdir($dir);
    }
}
