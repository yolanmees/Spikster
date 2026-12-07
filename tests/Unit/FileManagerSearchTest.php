<?php

namespace Tests\Unit;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;

class FileManagerSearchTest extends UnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-search-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web/alpha-folder', 0777, true);
        mkdir($this->base.'/web/beta-folder', 0777, true);

        file_put_contents($this->base.'/web/alpha.txt', 'a');
        file_put_contents($this->base.'/web/report.PDF', 'r');
        file_put_contents($this->base.'/web/notes.md', 'n');
        file_put_contents($this->base.'/web/app.log', 'connection refused on port 8080');
        file_put_contents($this->base.'/web/binary.dat', "needle\0payload");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_search_matches_file_names_without_case(): void
    {
        $this->assertSame(
            ['alpha-folder', 'alpha.txt'],
            $this->names($this->listing('ALPHA'))
        );
    }

    public function test_search_matches_folder_names(): void
    {
        $this->assertSame(
            ['beta-folder'],
            $this->names($this->listing('beta'))
        );
    }

    public function test_search_keeps_folders_before_files(): void
    {
        $this->assertSame(
            ['alpha-folder', 'alpha.txt'],
            $this->names($this->listing('alpha'))
        );
    }

    public function test_empty_search_returns_everything(): void
    {
        $this->assertSame(
            ['alpha-folder', 'beta-folder', 'alpha.txt', 'app.log', 'binary.dat', 'notes.md', 'report.PDF'],
            $this->names($this->listing(''))
        );
    }

    public function test_search_that_matches_nothing_returns_no_entries(): void
    {
        $this->assertSame([], $this->names($this->listing('missing')));
    }

    public function test_search_is_trimmed_and_capped(): void
    {
        $this->assertSame('alpha', FileManager::normalizeSearch('  alpha  '));
        $this->assertSame(
            FileManager::MAX_SEARCH_LENGTH,
            strlen(FileManager::normalizeSearch(str_repeat('x', FileManager::MAX_SEARCH_LENGTH + 50)))
        );
    }

    public function test_content_search_finds_text_inside_files(): void
    {
        $this->assertSame(
            ['app.log'],
            $this->names($this->listing('CONNECTION REFUSED', true))
        );
    }

    public function test_content_search_still_matches_file_and_folder_names(): void
    {
        $this->assertSame(
            ['alpha-folder', 'alpha.txt'],
            $this->names($this->listing('alpha', true))
        );
    }

    public function test_content_search_skips_binary_files(): void
    {
        $this->assertSame([], $this->names($this->listing('needle', true)));
    }

    public function test_content_search_skips_large_files(): void
    {
        file_put_contents(
            $this->base.'/web/big.log',
            str_repeat('x', FileManager::MAX_CONTENT_SEARCH_BYTES + 1).'needle'
        );

        try {
            $this->assertSame([], $this->names($this->listing('needle', true)));
        } finally {
            unlink($this->base.'/web/big.log');
        }
    }

    /**
     * @return mixed
     */
    private function listing(string $search, bool $searchContents = false)
    {
        return (new FileManager($this->base))->fetchServerContents('web', $this->base, 'site-uuid=demo/web', false, 'name', $search, $searchContents)['pathContents'];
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
