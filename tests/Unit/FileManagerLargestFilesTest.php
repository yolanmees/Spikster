<?php

namespace Tests\Unit;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FileManagerLargestFilesTest extends UnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-fm-largest-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web/nested', 0777, true);
        mkdir($this->base.'/web/other', 0777, true);
        file_put_contents($this->base.'/web/index.php', str_repeat('a', 100));
        file_put_contents($this->base.'/web/nested/big.log', str_repeat('b', 5000));
        file_put_contents($this->base.'/web/nested/.secret', str_repeat('c', 2000));
        file_put_contents($this->base.'/web/other/tiny.txt', str_repeat('d', 10));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_largest_files_are_not_part_of_a_normal_listing(): void
    {
        $result = $this->listing();

        $this->assertArrayNotHasKey('largestFiles', $result);
    }

    public function test_largest_files_include_nested_and_hidden_files_in_size_order(): void
    {
        [$files, $truncated] = (new FileManager($this->base))->largestFiles($this->base.'/web');

        $this->assertFalse($truncated);
        $this->assertSame(['big.log', '.secret', 'index.php', 'tiny.txt'], array_column($files, 'filename'));
        $this->assertSame([5000, 2000, 100, 10], array_column($files, 'size'));
        $this->assertSame($this->base.'/web/nested/big.log', $files[0]['pathName']);
    }

    public function test_largest_files_respect_the_limit(): void
    {
        [$files] = (new FileManager($this->base))->largestFiles($this->base.'/web', 2);

        $this->assertCount(2, $files);
        $this->assertSame(['big.log', '.secret'], array_column($files, 'filename'));
    }

    public function test_largest_files_mark_a_capped_scan(): void
    {
        [$files, $truncated] = (new FileManager($this->base))->largestFiles($this->base.'/web', 2, 2);

        $this->assertTrue($truncated);
        $this->assertCount(2, $files);
    }

    public function test_largest_files_stay_inside_the_allowed_base(): void
    {
        $this->expectException(HttpException::class);

        (new FileManager($this->base))->largestFiles($this->base.'/../');
    }

    /**
     * @return array<string, mixed>
     */
    private function listing(): array
    {
        return (new FileManager($this->base))->fetchServerContents(
            'web', $this->base, 'site-uuid=demo/web'
        );
    }
}
