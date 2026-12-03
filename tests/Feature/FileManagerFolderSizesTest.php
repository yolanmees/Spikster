<?php

namespace Tests\Feature;

use App\Services\FileManager;
use Mockery;
use Tests\TestCase;

class FileManagerFolderSizesTest extends TestCase
{
    public function test_sizes_query_enables_folder_sizes(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', '', false, true)
            ->andReturn($this->listingResult(2000));
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&sizes=1')
            ->assertOk()
            ->assertSee('Hide folder sizes')
            ->assertSee('2 KB');
    }

    public function test_sizes_setting_is_remembered_without_query_param(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', '', false, true)
            ->andReturn($this->listingResult(2000));
        $this->app->instance(FileManager::class, $manager);

        $this->withSession(['file_manager.show_sizes' => true])
            ->actingAsUser()
            ->get('/files?site-uuid=demo/web')
            ->assertOk()
            ->assertSee('Hide folder sizes');
    }

    public function test_folder_sizes_are_off_by_default(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', '', false, false)
            ->andReturn($this->listingResult(2000));
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web')
            ->assertOk()
            ->assertSee('Show folder sizes')
            ->assertDontSee('2 KB');
    }

    /**
     * @return array<string, mixed>
     */
    private function listingResult(int $bytes): array
    {
        return [
            'pathContents' => collect([
                [
                    'folder_name' => 'public',
                    'type' => 'folder',
                    'hidden' => false,
                    'size' => $bytes,
                    'size_truncated' => false,
                ],
            ]),
            'params' => null,
            'path' => 'demo/web',
            'queryPath' => 'site-uuid=demo/web',
            'headers' => ['site-uuid=demo', 'web'],
        ];
    }
}
