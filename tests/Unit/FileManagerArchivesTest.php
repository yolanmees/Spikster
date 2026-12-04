<?php

namespace Tests\Unit;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;
use ZipArchive;

class FileManagerArchivesTest extends UnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-fm-archive-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web', 0777, true);
        file_put_contents($this->base.'/web/index.php', 'hello');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_a_file_can_be_compressed_and_extracted(): void
    {
        $manager = new FileManager($this->base);

        $archive = $manager->compress($this->base.'/web/index.php');
        $this->assertSame($this->base.'/web/index.php.zip', $archive);
        $this->assertFileExists($archive);

        $target = $manager->extract($archive);
        $this->assertSame($this->base.'/web/index.php-extracted', $target);
        $this->assertSame('hello', file_get_contents($target.'/index.php'));
    }

    public function test_a_folder_is_archived_with_relative_entry_names(): void
    {
        mkdir($this->base.'/web/assets');
        file_put_contents($this->base.'/web/assets/style.css', 'body{}');

        $manager = new FileManager($this->base);
        $archive = $manager->compress($this->base.'/web/assets');

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($archive) === true);
        $this->assertNotFalse($zip->locateName('assets/style.css'));
        $zip->close();

        $target = $manager->extract($archive);
        $this->assertSame('body{}', file_get_contents($target.'/assets/style.css'));
    }

    public function test_existing_targets_are_not_overwritten(): void
    {
        $manager = new FileManager($this->base);

        $this->assertNotFalse($manager->compress($this->base.'/web/index.php'));
        $this->assertFalse($manager->compress($this->base.'/web/index.php'));

        $archive = $this->base.'/web/index.php.zip';
        $this->assertNotFalse($manager->extract($archive));
        $this->assertFalse($manager->extract($archive));
    }

    public function test_non_zip_and_missing_sources_are_rejected(): void
    {
        $manager = new FileManager($this->base);

        $this->assertFalse($manager->compress($this->base.'/web/missing.php'));
        $this->assertFalse($manager->extract($this->base.'/web/index.php'));
    }

    public function test_unsafe_archive_entries_are_rejected(): void
    {
        $this->assertTrue(FileManager::safeArchiveEntry('folder/file.txt'));
        $this->assertTrue(FileManager::safeArchiveEntry('folder/'));
        $this->assertFalse(FileManager::safeArchiveEntry('../outside.txt'));
        $this->assertFalse(FileManager::safeArchiveEntry('/etc/passwd'));
        $this->assertFalse(FileManager::safeArchiveEntry('folder/../outside.txt'));
        $this->assertFalse(FileManager::safeArchiveEntry('C:\\windows\\file.txt'));
    }

    public function test_an_archive_with_traversal_is_not_extracted(): void
    {
        $archive = $this->base.'/web/evil.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($archive, ZipArchive::CREATE) === true);
        $zip->addFromString('../outside.txt', 'nope');
        $zip->close();

        $manager = new FileManager($this->base);

        $this->assertFalse($manager->extract($archive));
        $this->assertFileDoesNotExist($this->base.'/web/evil-extracted');
    }

    public function test_site_root_cannot_be_archived(): void
    {
        $manager = new FileManager($this->base);

        $this->assertFalse($manager->compress($this->base.'/web'));
    }

    public function test_paths_outside_the_base_are_denied(): void
    {
        $manager = new FileManager($this->base);

        $this->expectException(HttpException::class);
        $manager->compress('/etc/passwd');
    }
}
