<?php

namespace Tests\Unit;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;

class FileManagerSortTest extends UnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-sort-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web/beta', 0777, true);
        mkdir($this->base.'/web/alpha', 0777, true);

        file_put_contents($this->base.'/web/z.txt', str_repeat('z', 1));
        file_put_contents($this->base.'/web/a.php', str_repeat('a', 100));
        file_put_contents($this->base.'/web/m.js', str_repeat('m', 10));

        touch($this->base.'/web/z.txt', time() - 300);
        touch($this->base.'/web/a.php', time() - 200);
        touch($this->base.'/web/m.js', time() - 100);
        clearstatcache();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_name_sort_keeps_folders_first_and_orders_names(): void
    {
        $this->assertSame(
            ['alpha', 'beta', 'a.php', 'm.js', 'z.txt'],
            $this->names($this->listing('name'))
        );
    }

    public function test_size_sort_puts_largest_files_first(): void
    {
        $this->assertSame(
            ['alpha', 'beta', 'a.php', 'm.js', 'z.txt'],
            $this->names($this->listing('size'))
        );
    }

    public function test_modified_sort_puts_newest_files_first(): void
    {
        $this->assertSame(
            ['alpha', 'beta', 'm.js', 'a.php', 'z.txt'],
            $this->names($this->listing('modified'))
        );
    }

    public function test_type_sort_orders_files_by_extension(): void
    {
        $this->assertSame(
            ['alpha', 'beta', 'm.js', 'a.php', 'z.txt'],
            $this->names($this->listing('type'))
        );
    }

    public function test_unknown_sort_falls_back_to_name(): void
    {
        $this->assertSame(
            ['alpha', 'beta', 'a.php', 'm.js', 'z.txt'],
            $this->names($this->listing('dangerous value'))
        );
    }

    /**
     * @return mixed
     */
    private function listing(string $sort)
    {
        return (new FileManager($this->base))->fetchServerContents('web', $this->base, 'site-uuid=demo/web', false, $sort)['pathContents'];
    }

    /**
     * @param  mixed  $contents
     * @return list<string>
     */
    private function names($contents): array
    {
        return array_map(
            fn (array $item): string => (string) ($item['filename'] ?? $item['folder_name'] ?? ''),
            $contents->all()
        );
    }
}
