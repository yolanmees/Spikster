<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\ConfigFiles;
use App\Models\Site;
use App\Services\ConfigFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ConfigFilesTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-cf-live-'.Str::random(8);
        $this->app->instance(ConfigFileService::class, new ConfigFileService($this->base));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->base);

        parent::tearDown();
    }

    public function test_mount_loads_the_htaccess_file(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->base.'/webuser/web/public/.htaccess';
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, 'deny from all');

        Livewire::test(ConfigFiles::class, ['site' => $site])
            ->assertSet('file', '.htaccess')
            ->assertSet('content', 'deny from all');
    }

    public function test_select_file_loads_web_config(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->base.'/webuser/web/public/web.config';
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, '<configuration />');

        Livewire::test(ConfigFiles::class, ['site' => $site])
            ->call('selectFile', 'web.config')
            ->assertSet('file', 'web.config')
            ->assertSet('content', '<configuration />');
    }

    public function test_save_writes_the_content(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        Livewire::test(ConfigFiles::class, ['site' => $site])
            ->set('content', 'Options -Indexes')
            ->call('save')
            ->assertSet('error', false)
            ->assertSee('.htaccess saved.');

        $this->assertSame(
            'Options -Indexes',
            file_get_contents($this->base.'/webuser/web/public/.htaccess')
        );
    }

    public function test_unknown_file_name_is_rejected(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        Livewire::test(ConfigFiles::class, ['site' => $site])
            ->call('selectFile', '../.env')
            ->assertSet('file', '.htaccess')
            ->assertSet('error', true)
            ->assertSee('Only .htaccess and web.config');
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
