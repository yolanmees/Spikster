<?php

namespace Tests\Unit;

use App\Services\MigrationBackupReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MigrationBackupReaderTest extends TestCase
{
    /** @var list<string> */
    private array $tempPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->tempPaths as $path) {
            if (is_dir($path)) {
                (new Process(['rm', '-rf', $path]))->run();
            } elseif (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $files
     */
    private function archive(array $files, string $name = 'backup.tar.gz'): UploadedFile
    {
        $dir = sys_get_temp_dir().'/spikster-migration-'.Str::random(12);
        mkdir($dir.'/export', 0755, true);
        $this->tempPaths[] = $dir;

        foreach ($files as $path => $contents) {
            $target = $dir.'/'.$path;
            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            file_put_contents($target, $contents);
        }

        $archive = $dir.'.tar.gz';
        $this->tempPaths[] = $archive;
        (new Process(['tar', '-czf', $archive, '-C', $dir, '.']))->mustRun();

        return new UploadedFile($archive, $name, 'application/gzip', null, true);
    }

    public function test_reader_finds_the_export_and_lists_other_backup_parts(): void
    {
        $file = $this->archive([
            'export/migration.json' => '{"sites":[{"domain":"backup.example.com"}]}',
            'files.tar.gz' => 'files',
            'database.sql.gz' => 'dump',
        ]);

        $result = (new MigrationBackupReader)->read($file);

        $this->assertTrue($file->isFile());
        $this->assertSame('backup.example.com', $result['data']['sites'][0]['domain']);
        $this->assertSame('./export/migration.json', $result['export_file']);
        $this->assertContains('./files.tar.gz', $result['other_files']);
        $this->assertContains('./database.sql.gz', $result['other_files']);
        $this->assertNotContains('./export/migration.json', $result['other_files']);
    }

    public function test_reader_prefers_a_known_export_name(): void
    {
        $file = $this->archive([
            'export/other.json' => '{"sites":[]}',
            'export/migration.json' => '{"sites":[{"domain":"chosen.example.com"}]}',
        ]);

        $result = (new MigrationBackupReader)->read($file);

        $this->assertSame('chosen.example.com', $result['data']['sites'][0]['domain']);
        $this->assertStringEndsWith('migration.json', $result['export_file']);
    }

    public function test_reader_rejects_an_archive_without_a_json_export(): void
    {
        $file = $this->archive(['files.tar.gz' => 'files']);

        try {
            (new MigrationBackupReader)->read($file);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
    }

    public function test_reader_rejects_broken_json_and_unsafe_paths(): void
    {
        try {
            (new MigrationBackupReader)->read($this->archive(['export/migration.json' => '{not json']));
            $this->fail('Expected a validation error for broken JSON.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }

        $dir = sys_get_temp_dir().'/spikster-migration-'.Str::random(12);
        mkdir($dir.'/export', 0755, true);
        $this->tempPaths[] = $dir;
        file_put_contents($dir.'/..evil.json', '{"sites":[]}');
        $archive = $dir.'.tar.gz';
        $this->tempPaths[] = $archive;
        (new Process(['tar', '-czf', $archive, '-C', $dir, '..evil.json']))->mustRun();

        try {
            (new MigrationBackupReader)->read(new UploadedFile($archive, 'bad.tar.gz', 'application/gzip', null, true));
            $this->fail('Expected a validation error for an unsafe path.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
    }

    public function test_backup_detection_uses_the_file_name(): void
    {
        $reader = new MigrationBackupReader;

        $this->assertTrue($reader->isBackup($this->archive([], 'site.tar.gz')));
        $this->assertTrue($reader->isBackup($this->archive([], 'site.TGZ')));
        $this->assertFalse($reader->isBackup(UploadedFile::fake()->create('export.json', 1)));
    }
}
