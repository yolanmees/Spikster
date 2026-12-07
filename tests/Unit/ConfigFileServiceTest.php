<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\ConfigFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConfigFileServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $base;

    private ConfigFileService $files;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-cf-'.Str::random(8);
        $this->files = new ConfigFileService($this->base);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->base)) {
            $this->removeTree($this->base);
        }

        parent::tearDown();
    }

    public function test_file_name_only_allows_the_two_known_names(): void
    {
        $this->assertSame('.htaccess', ConfigFileService::fileName(' .HTACCESS '));
        $this->assertSame('web.config', ConfigFileService::fileName('WEB.CONFIG'));

        $this->expectException(\InvalidArgumentException::class);
        ConfigFileService::fileName('../.env');
    }

    public function test_path_stays_inside_the_site_document_root(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->assertSame(
            $this->base.'/webuser/web/public/.htaccess',
            $this->files->path($site, '.htaccess')
        );
    }

    public function test_path_rejects_an_unsafe_user_name(): void
    {
        $site = Site::factory()->create(['username' => '../evil', 'basepath' => '/public']);

        $this->expectException(\InvalidArgumentException::class);
        $this->files->path($site, '.htaccess');
    }

    public function test_read_returns_an_empty_string_for_a_missing_file(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->assertSame('', $this->files->read($site, '.htaccess'));
    }

    public function test_write_keeps_a_backup_of_the_old_file(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->files->path($site, '.htaccess');
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, 'old rules');

        $this->assertTrue($this->files->write($site, '.htaccess', 'new rules'));
        $this->assertSame('new rules', file_get_contents($path));
        $this->assertSame('old rules', file_get_contents($path.'.spikster-backup'));
    }

    public function test_write_creates_the_folder_and_the_file(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->files->path($site, 'web.config');

        $this->assertTrue($this->files->write($site, 'web.config', '<configuration />'));
        $this->assertSame('<configuration />', file_get_contents($path));
    }

    public function test_write_rejects_a_file_that_is_too_large(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->expectException(\InvalidArgumentException::class);
        $this->files->write($site, '.htaccess', str_repeat('a', ConfigFileService::MAX_BYTES + 1));
    }

    public function test_write_rejects_null_bytes(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->expectException(\InvalidArgumentException::class);
        $this->files->write($site, '.htaccess', "deny from all\0");
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->expectException(\RuntimeException::class);
        $this->files->write($site, '.htaccess', 'deny from all');
    }

    public function test_read_rejects_a_file_that_is_too_large(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->files->path($site, '.htaccess');
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, str_repeat('a', ConfigFileService::MAX_BYTES + 1));

        $this->expectException(\RuntimeException::class);
        $this->files->read($site, '.htaccess');
    }

    public function test_restore_puts_back_the_saved_version_and_keeps_the_live_one(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);
        $path = $this->files->path($site, '.htaccess');
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, 'old rules');

        $this->assertTrue($this->files->write($site, '.htaccess', 'new rules'));
        $this->assertTrue($this->files->hasBackup($site, '.htaccess'));
        $this->assertTrue($this->files->restore($site, '.htaccess'));

        $this->assertSame('old rules', file_get_contents($path));
        $this->assertSame('new rules', file_get_contents($path.'.spikster-backup'));
    }

    public function test_restore_without_a_saved_version_returns_false(): void
    {
        $site = Site::factory()->create(['username' => 'webuser', 'basepath' => '/public']);

        $this->assertFalse($this->files->hasBackup($site, '.htaccess'));
        $this->assertFalse($this->files->restore($site, '.htaccess'));
    }

    public function test_restore_rejects_the_panel_site(): void
    {
        $site = Site::factory()->panel()->create(['username' => 'webuser', 'basepath' => '/public']);
        $backup = $this->files->path($site, '.htaccess').'.spikster-backup';
        mkdir(dirname($backup), 0755, true);
        file_put_contents($backup, 'old rules');

        $this->expectException(\RuntimeException::class);
        $this->files->restore($site, '.htaccess');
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
