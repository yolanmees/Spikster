<?php

namespace Tests\Feature;

use App\Services\FileManager;
use Mockery;
use Tests\TestCase;

class FileManagerHiddenFilesTest extends TestCase
{
    public function test_hidden_files_query_enables_hidden_entries(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', true, 'name', '', false, false)
            ->andReturn([
                'pathContents' => collect(),
                'params' => null,
                'path' => '',
                'queryPath' => 'site-uuid=demo/web',
                'headers' => ['site-uuid=demo', 'web'],
            ]);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&hidden=1')
            ->assertOk()
            ->assertSee('Hide hidden files');

        $this->assertTrue(session('file_manager.show_hidden'));
    }

    public function test_hidden_setting_is_remembered_without_query_param(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', true, 'name', '', false, false)
            ->andReturn([
                'pathContents' => collect(),
                'params' => null,
                'path' => '',
                'queryPath' => 'site-uuid=demo/web',
                'headers' => ['site-uuid=demo', 'web'],
            ]);
        $this->app->instance(FileManager::class, $manager);

        $this->withSession(['file_manager.show_hidden' => true])
            ->actingAsUser()
            ->get('/files?site-uuid=demo/web')
            ->assertOk()
            ->assertSee('Hide hidden files');
    }
}
