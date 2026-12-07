<?php

namespace Tests\Feature;

use App\Services\FileManager;
use Mockery;
use Tests\TestCase;

class FileManagerLargestFilesTest extends TestCase
{
    public function test_largest_query_enables_the_largest_files_panel(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', '', false, false)
            ->andReturn($this->listingResult());
        $manager->shouldReceive('largestFiles')
            ->once()
            ->with('demo/web/')
            ->andReturn([[$this->largestResult()], false]);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&largest=1')
            ->assertOk()
            ->assertSee('Hide largest files')
            ->assertSee('Largest files')
            ->assertSee('big.log')
            ->assertSee('5 KB');
    }

    public function test_largest_setting_is_remembered_without_query_param(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->andReturn($this->listingResult());
        $manager->shouldReceive('largestFiles')
            ->once()
            ->with('demo/web/')
            ->andReturn([[$this->largestResult()], false]);
        $this->app->instance(FileManager::class, $manager);

        $this->withSession(['file_manager.show_largest' => true])
            ->actingAsUser()
            ->get('/files?site-uuid=demo/web')
            ->assertOk()
            ->assertSee('Hide largest files');
    }

    public function test_largest_files_are_off_by_default(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->andReturn($this->listingResult());
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web')
            ->assertOk()
            ->assertSee('Show largest files')
            ->assertDontSee('Top 10, nested files included', false);
    }

    public function test_largest_query_is_kept_out_of_folder_links(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->andReturn($this->listingResult());
        $manager->shouldReceive('largestFiles')
            ->once()
            ->andReturn([[$this->largestResult()], false]);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&largest=1')
            ->assertOk()
            ->assertDontSee('site-uuid=demo%2Fweb/largest=1', false);
    }

    /**
     * @return array<string, mixed>
     */
    private function listingResult(): array
    {
        return [
            'pathContents' => collect(),
            'params' => null,
            'path' => 'demo/web',
            'queryPath' => 'site-uuid=demo/web',
            'headers' => ['site-uuid=demo', 'web'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function largestResult(): array
    {
        return [
            'filename' => 'big.log',
            'size' => 5000,
            'pathName' => '/home/demo/web/big.log',
        ];
    }
}
