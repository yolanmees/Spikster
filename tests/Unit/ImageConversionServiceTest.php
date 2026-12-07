<?php

namespace Tests\Unit;

use App\Services\ImageConversionService;
use GdImage;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ImageConversionServiceTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is not available.');
        }

        $this->base = sys_get_temp_dir().'/spikster-image-feature-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web', 0777, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->base)) {
            File::deleteDirectory($this->base);
        }

        parent::tearDown();
    }

    public function test_converts_png_to_webp_without_changing_the_source(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('WebP output is not available.');
        }

        $source = $this->makePng('photo.png');
        $service = new ImageConversionService($this->base);

        $target = $service->convert($source, 'webp');

        $this->assertIsString($target);
        $this->assertSame($this->base.'/web/photo.webp', $target);
        $this->assertFileExists($target);
        $this->assertSame('image/webp', mime_content_type($target));
        $this->assertSame('image/png', mime_content_type($source));
    }

    public function test_does_not_overwrite_an_existing_converted_file(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('WebP output is not available.');
        }

        $source = $this->makePng('logo.png');
        file_put_contents($this->base.'/web/logo.webp', 'keep me');
        $service = new ImageConversionService($this->base);

        $this->assertFalse($service->convert($source, 'webp'));
        $this->assertSame('keep me', file_get_contents($this->base.'/web/logo.webp'));
    }

    public function test_rejects_non_image_files_and_unknown_formats(): void
    {
        $source = $this->base.'/web/notes.txt';
        file_put_contents($source, 'not an image');
        $service = new ImageConversionService($this->base);

        $this->assertFalse($service->convert($source, 'webp'));
        $this->assertFalse($service->convert($this->makePng('picture.png'), 'jpg'));
    }

    public function test_outside_path_is_forbidden(): void
    {
        $service = new ImageConversionService($this->base);

        try {
            $service->convert('/etc/passwd', 'webp');
            $this->fail('A path outside the allowed base must be refused.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_avif_is_only_used_when_the_php_build_supports_it(): void
    {
        $source = $this->makePng('banner.png');
        $service = new ImageConversionService($this->base);

        if (! function_exists('imageavif')) {
            $this->assertFalse($service->convert($source, 'avif'));
            $this->assertNotContains('avif', ImageConversionService::supportedFormats());

            return;
        }

        $target = $service->convert($source, 'avif');

        $this->assertIsString($target);
        $this->assertSame('image/avif', mime_content_type($target));
    }

    private function makePng(string $name): string
    {
        $path = $this->base.'/web/'.$name;
        $image = imagecreatetruecolor(2, 2);
        $this->assertInstanceOf(GdImage::class, $image);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 60, 90));
        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }
}
