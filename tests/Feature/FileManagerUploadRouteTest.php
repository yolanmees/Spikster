<?php

namespace Tests\Feature;

use App\Services\FileManager;
use Illuminate\Http\UploadedFile;
use Mockery;
use Tests\TestCase;

class FileManagerUploadRouteTest extends TestCase
{
    public function test_upload_route_stores_the_file(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('upload')
            ->once()
            ->with('demo/web', Mockery::type(UploadedFile::class))
            ->andReturn(true);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->post('/files/upload', [
            'path' => 'demo/web',
            'upload' => UploadedFile::fake()->create('note.txt', 1),
        ])->assertRedirect()->assertSessionHas('success', 'File uploaded successfully.');
    }

    public function test_upload_route_reports_a_failed_save(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('upload')
            ->once()
            ->with('demo/web', Mockery::type(UploadedFile::class))
            ->andReturn(false);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->post('/files/upload', [
            'path' => 'demo/web',
            'upload' => UploadedFile::fake()->create('note.txt', 1),
        ])->assertRedirect()->assertSessionHas('error', 'File could not be uploaded.');
    }

    public function test_upload_route_requires_a_file(): void
    {
        $this->actingAsUser()->post('/files/upload', [
            'path' => 'demo/web',
        ])->assertSessionHasErrors('upload');
    }
}
