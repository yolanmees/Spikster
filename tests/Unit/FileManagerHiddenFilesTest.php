<?php

namespace Tests\Unit;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;

class FileManagerHiddenFilesTest extends UnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-fm-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web/public', 0777, true);
        mkdir($this->base.'/web/.secret', 0777, true);
        file_put_contents($this->base.'/web/.env', 'APP_KEY=test');
        file_put_contents($this->base.'/web/.htaccess', 'deny from all');
        file_put_contents($this->base.'/web/index.php', '<?php');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_hidden_entries_are_hidden_by_default(): void
    {
        $result = (new FileManager($this->base))->fetchServerContents('web', $this->base, 'site-uuid=demo/web');

        $names = $this->names($result['pathContents']);
        sort($names);

        $this->assertSame(['index.php', 'public'], $names);
    }

    public function test_hidden_entries_can_be_shown(): void
    {
        $result = (new FileManager($this->base))->fetchServerContents('web', $this->base, 'site-uuid=demo/web', true);

        $names = $this->names($result['pathContents']);
        sort($names);

        $this->assertSame(['.env', '.htaccess', '.secret', 'index.php', 'public'], $names);
    }

    public function test_each_entry_has_a_hidden_flag(): void
    {
        $result = (new FileManager($this->base))->fetchServerContents('web', $this->base, 'site-uuid=demo/web', true);

        $flags = [];
        foreach ($result['pathContents'] as $item) {
            $this->assertArrayHasKey('hidden', $item);
            $flags[$this->entryName($item)] = $item['hidden'];
        }

        $this->assertTrue($flags['.env']);
        $this->assertTrue($flags['.secret']);
        $this->assertFalse($flags['index.php']);
        $this->assertFalse($flags['public']);
    }

    public function test_hidden_entries_stay_inside_the_allowed_directory(): void
    {
        $manager = new FileManager($this->base.'/web');

        $result = $manager->fetchServerContents('public', $this->base.'/web', 'site-uuid=demo/web/public', true);

        $this->assertSame([], $this->names($result['pathContents']));
    }

    /**
     * @param  mixed  $contents
     * @return list<string>
     */
    private function names($contents): array
    {
        return array_map(fn (array $item): string => $this->entryName($item), $contents->all());
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function entryName(array $item): string
    {
        return (string) ($item['filename'] ?? $item['folder_name'] ?? '');
    }
}
