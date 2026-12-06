<?php

namespace Tests\Feature;

use App\Services\FileManager;
use App\Services\ImageConversionService;
use Mockery;
use Tests\TestCase;

class FileManagerImageConvertTest extends TestCase
{
    public function test_convert_route_writes_the_new_image_and_shows_success(): void
    {
        $images = Mockery::mock(ImageConversionService::class);
        $images->shouldReceive('convert')
            ->once()
            ->with('/home/site/photo.png', 'webp')
            ->andReturn('/home/site/photo.webp');
        $this->app->instance(ImageConversionService::class, $images);

        $this->actingAsUser()->post(route('files.image.convert'), [
            'pathName' => '/home/site/photo.png',
            'format' => 'webp',
        ])->assertRedirect();

        $this->assertSame('Image converted: photo.webp', session('success'));
    }

    public function test_failed_conversion_shows_an_error(): void
    {
        $images = Mockery::mock(ImageConversionService::class);
        $images->shouldReceive('convert')->once()->andReturnFalse();
        $this->app->instance(ImageConversionService::class, $images);

        $this->actingAsUser()->post(route('files.image.convert'), [
            'pathName' => '/home/site/photo.png',
            'format' => 'avif',
        ])->assertRedirect();

        $this->assertSame('Image could not be converted. Check the file and format.', session('error'));
    }

    public function test_format_is_validated(): void
    {
        $this->actingAsUser()->post(route('files.image.convert'), [
            'pathName' => '/home/site/photo.png',
            'format' => 'svg',
        ])->assertSessionHasErrors('format');
    }

    public function test_file_list_shows_the_convert_action(): void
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
            ->assertSee('Convert image')
            ->assertSee('WebP')
            ->assertSee('AVIF');
    }
}
