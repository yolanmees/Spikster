<?php

namespace Tests\Feature;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\TestCase;
use ZipArchive;

class FileManagerArchivesTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-fm-archive-feature-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web', 0777, true);
        file_put_contents($this->base.'/web/index.php', 'hello');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_compress_form_creates_an_archive(): void
    {
        $this->app->instance(FileManager::class, new FileManager($this->base));

        $this->actingAsUser()->post(route('files.compress'), [
            'pathName' => $this->base.'/web/index.php',
        ])->assertRedirect();

        $this->assertFileExists($this->base.'/web/index.php.zip');
        $this->assertSame('Archive created: index.php.zip', session('success'));
    }

    public function test_extract_form_unpacks_an_archive(): void
    {
        $archive = $this->base.'/web/site.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($archive, ZipArchive::CREATE) === true);
        $zip->addFromString('index.php', 'hello');
        $zip->close();

        $this->app->instance(FileManager::class, new FileManager($this->base));

        $this->actingAsUser()->post(route('files.extract'), [
            'pathName' => $archive,
        ])->assertRedirect();

        $this->assertSame('hello', file_get_contents($this->base.'/web/site-extracted/index.php'));
        $this->assertSame('Archive extracted to site-extracted', session('success'));
    }

    public function test_outside_path_is_forbidden(): void
    {
        $this->app->instance(FileManager::class, new FileManager($this->base));

        $this->actingAsUser()->post(route('files.compress'), [
            'pathName' => '/etc/passwd',
        ])->assertForbidden();
    }

    public function test_file_list_shows_archive_actions(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->andReturn([
                'pathContents' => collect(),
                'params' => null,
                'path' => '',
                'queryPath' => '',
                'headers' => [],
            ]);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files')
            ->assertOk()
            ->assertSee('Compress')
            ->assertSee('Extract');
    }
}
