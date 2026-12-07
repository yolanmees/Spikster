<?php

namespace Tests\Feature;

use App\Services\FileManager;
use Mockery;
use Tests\TestCase;

class FileManagerSortTest extends TestCase
{
    public function test_sort_query_reaches_the_listing(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'size', '', false, false)
            ->andReturn([
                'pathContents' => collect(),
                'params' => null,
                'path' => '',
                'queryPath' => 'site-uuid=demo%2Fweb',
                'headers' => ['site-uuid=demo', 'web'],
            ]);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&sort=size')
            ->assertOk()
            ->assertSee('sort=size', false);
    }

    public function test_unknown_sort_is_normalized(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', '', false, false)
            ->andReturn([
                'pathContents' => collect(),
                'params' => null,
                'path' => '',
                'queryPath' => 'site-uuid=demo%2Fweb',
                'headers' => ['site-uuid=demo', 'web'],
            ]);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&sort=bad')
            ->assertOk()
            ->assertSee('sort=name', false);
    }
}
