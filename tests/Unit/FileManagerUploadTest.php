<?php

namespace Tests\Unit;

use App\Services\FileManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FileManagerUploadTest extends UnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-fm-upload-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web', 0777, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_a_file_can_be_uploaded(): void
    {
        $file = UploadedFile::fake()->create('hello.txt', 10);

        $manager = new FileManager($this->base);

        $this->assertTrue($manager->upload($this->base.'/web', $file));
        $this->assertFileExists($this->base.'/web/hello.txt');
    }

    public function test_upload_rejects_empty_name(): void
    {
        $file = UploadedFile::fake()->create('', 10);

        $manager = new FileManager($this->base);

        $this->assertFalse($manager->upload($this->base.'/web', $file));
    }

    public function test_paths_outside_the_base_are_denied(): void
    {
        $file = UploadedFile::fake()->create('hello.txt', 10);

        $manager = new FileManager($this->base);

        $this->expectException(HttpException::class);
        $manager->upload('/etc', $file);
    }

    public function test_upload_into_the_base_root_is_rejected(): void
    {
        $file = UploadedFile::fake()->create('hello.txt', 10);

        $manager = new FileManager($this->base);

        $this->expectException(HttpException::class);
        $manager->upload($this->base, $file);
    }
}
