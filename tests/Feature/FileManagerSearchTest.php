<?php

namespace Tests\Feature;

use App\Services\FileManager;
use Mockery;
use Tests\TestCase;

class FileManagerSearchTest extends TestCase
{
    public function test_search_query_reaches_the_listing(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', 'report', false, false)
            ->andReturn($this->listingResult());
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&search=report')
            ->assertOk()
            ->assertSee('name="search"', false)
            ->assertSee('value="report"', false);
    }

    public function test_search_is_kept_out_of_folder_links(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', 'report', false, false)
            ->andReturn($this->listingResult());
        $this->app->instance(FileManager::class, $manager);

        $response = $this->actingAsUser()->get('/files?site-uuid=demo/web&search=report');

        $response->assertOk()->assertDontSee('site-uuid=demo%2Fweb/search=report', false);
    }

    public function test_search_is_remembered_by_sort_links(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', 'report', false, false)
            ->andReturn($this->listingResult());
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&search=report')
            ->assertOk()
            ->assertSee('sort=size&search=report', false);
    }

    public function test_content_search_query_reaches_the_listing(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->with(null, 'demo/web', 'site-uuid=demo%2Fweb', false, 'name', 'report', true, false)
            ->andReturn($this->listingResult());
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files?site-uuid=demo/web&search=report&content=1')
            ->assertOk()
            ->assertSee('name="content"', false)
            ->assertSee('checked', false)
            ->assertSee('sort=size&search=report&content=1', false);
    }

    /**
     * @return array<string, mixed>
     */
    private function listingResult(): array
    {
        return [
            'pathContents' => collect(),
            'params' => null,
            'path' => '',
            'queryPath' => 'site-uuid=demo%2Fweb',
            'headers' => ['site-uuid=demo', 'web'],
        ];
    }
}
