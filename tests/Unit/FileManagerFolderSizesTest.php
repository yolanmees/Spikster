<?php

namespace Tests\Unit;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;

class FileManagerFolderSizesTest extends UnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-fm-size-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web/small', 0777, true);
        mkdir($this->base.'/web/large/nested', 0777, true);
        file_put_contents($this->base.'/web/index.php', 'root');
        file_put_contents($this->base.'/web/small/index.php', str_repeat('a', 10));
        file_put_contents($this->base.'/web/large/a.txt', str_repeat('b', 1000));
        file_put_contents($this->base.'/web/large/.hidden', str_repeat('c', 200));
        file_put_contents($this->base.'/web/large/nested/deep.txt', str_repeat('d', 500));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_folder_sizes_are_off_by_default(): void
    {
        $result = $this->listing();

        foreach ($result['pathContents'] as $item) {
            if ($item['type'] === 'folder') {
                $this->assertArrayNotHasKey('size', $item);
            }
        }
    }

    public function test_folder_sizes_include_nested_and_hidden_files(): void
    {
        $folders = $this->folders($this->listing(true));

        $this->assertSame(1700, $folders['large']['size']);
        $this->assertFalse($folders['large']['size_truncated']);
        $this->assertSame(10, $folders['small']['size']);
    }

    public function test_folders_can_be_sorted_by_size(): void
    {
        $result = (new FileManager($this->base))->fetchServerContents(
            'web', $this->base, 'site-uuid=demo/web', false, 'size', '', false, true
        );

        $folders = array_values(array_filter(
            $result['pathContents']->all(),
            fn (array $item): bool => $item['type'] === 'folder'
        ));

        $this->assertSame(['large', 'small'], array_map(
            fn (array $item): string => $item['folder_name'],
            $folders
        ));
    }

    public function test_folder_size_scan_stops_at_the_file_limit(): void
    {
        [$size, $truncated] = FileManager::folderSize($this->base.'/web/large', 2);

        $this->assertTrue($truncated);
        $this->assertGreaterThan(0, $size);
        $this->assertLessThan(1700, $size);
        $this->assertSame('~1 KB', FileManager::formatSize(1200, true));
    }

    public function test_folder_size_ignores_symlink_loops(): void
    {
        symlink($this->base.'/web', $this->base.'/web/small/loop');

        $folders = $this->folders($this->listing(true));

        $this->assertSame(10, $folders['small']['size']);
    }

    /**
     * @return array<string, mixed>
     */
    private function listing(bool $showSizes = false): array
    {
        return (new FileManager($this->base))->fetchServerContents(
            'web', $this->base, 'site-uuid=demo/web', false, 'name', '', false, $showSizes
        );
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, array<string, mixed>>
     */
    private function folders(array $result): array
    {
        $folders = [];
        foreach ($result['pathContents'] as $item) {
            if ($item['type'] === 'folder') {
                $folders[$item['folder_name']] = $item;
            }
        }

        return $folders;
    }
}
