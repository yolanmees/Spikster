<?php

namespace Tests\Feature\Livewire;

use App\Livewire\StoreBrowser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StoreBrowserTest extends TestCase
{
    use RefreshDatabase;

    public function test_renders_store_packages(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->assertSee('WordPress')
            ->assertSee('CMS');
    }

    public function test_shows_offline_banner_when_store_unreachable(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreBrowser::class)
            ->assertSee('Store is offline');
    }

    public function test_falls_back_to_bundled_catalog_when_offline(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreBrowser::class)
            ->assertSee('WordPress');
    }

    public function test_install_dispatches_error_on_download_failure(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        config(['store.url' => 'http://nonexistent.test']);

        Livewire::test(StoreBrowser::class)
            ->call('install', 'wordpress', '6.7.0', str_repeat('a', 64), 'invalid-sig')
            ->assertDispatched('notify');
    }

    public function test_install_dispatches_error_on_bad_signature(): void
    {
        $content = 'test archive';
        $sha256 = hash('sha256', $content);

        Http::fake([
            '*/download' => Http::response(['download_url' => 'http://test.com/archive', 'sha256' => $sha256], 200),
            'http://test.com/archive' => Http::response($content, 200),
        ]);

        config(['store.url' => 'http://test.com', 'store.public_key' => '']);

        Livewire::test(StoreBrowser::class)
            ->call('install', 'wordpress', '6.7.0', $sha256, 'invalid-sig')
            ->assertDispatched('notify');
    }

    public function test_update_dispatches_error_on_download_failure(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        config(['store.url' => 'http://nonexistent.test']);

        Livewire::test(StoreBrowser::class)
            ->call('update', 'wordpress', '6.8.0', str_repeat('a', 64), 'invalid-sig', '6.7.0')
            ->assertDispatched('notify');
    }

    public function test_search_filters_packages_by_name(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('search', 'WordPress')
            ->assertSee('WordPress')
            ->assertDontSee('Static PHP');
    }

    public function test_search_filters_packages_by_summary(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'Blog platform', 'category' => 'CMS', 'version' => '6.7.0'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter site', 'category' => 'Starter', 'version' => '1.0.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('search', 'Blog')
            ->assertSee('WordPress')
            ->assertDontSee('Static PHP');
    }

    public function test_category_filter_filters_packages(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('category', 'CMS')
            ->assertSee('WordPress')
            ->assertDontSee('Static PHP');
    }

    public function test_clearing_search_shows_all_packages(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('search', 'WordPress')
            ->set('search', '')
            ->assertSee('WordPress')
            ->assertSee('Static PHP');
    }

    public function test_no_match_shows_empty_message(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('search', 'nonexistent')
            ->assertSee('No packages match your search');
    }

    public function test_sorts_by_name_ascending(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'zebra', 'display_name' => 'Zebra', 'summary' => 'Z', 'category' => 'Tool', 'version' => '1.0.0', 'published_at' => '2026-12-01T00:00:00Z'],
                    ['key' => 'alpha', 'display_name' => 'Alpha', 'summary' => 'A', 'category' => 'CMS', 'version' => '2.0.0', 'published_at' => '2026-12-15T00:00:00Z'],
                ],
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->set('sortBy', 'name_asc');

        $packages = $component->get('filteredPackages');
        $this->assertEquals('Alpha', $packages[0]['display_name']);
        $this->assertEquals('Zebra', $packages[1]['display_name']);
    }

    public function test_sorts_by_name_descending(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'alpha', 'display_name' => 'Alpha', 'summary' => 'A', 'category' => 'CMS', 'version' => '2.0.0', 'published_at' => '2026-12-15T00:00:00Z'],
                    ['key' => 'zebra', 'display_name' => 'Zebra', 'summary' => 'Z', 'category' => 'Tool', 'version' => '1.0.0', 'published_at' => '2026-12-01T00:00:00Z'],
                ],
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->set('sortBy', 'name_desc');

        $packages = $component->get('filteredPackages');
        $this->assertEquals('Zebra', $packages[0]['display_name']);
        $this->assertEquals('Alpha', $packages[1]['display_name']);
    }

    public function test_sorts_by_newest_first(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'old', 'display_name' => 'Old Package', 'summary' => 'Old', 'category' => 'CMS', 'version' => '1.0.0', 'published_at' => '2026-12-01T00:00:00Z'],
                    ['key' => 'new', 'display_name' => 'New Package', 'summary' => 'New', 'category' => 'Tool', 'version' => '2.0.0', 'published_at' => '2026-12-15T00:00:00Z'],
                ],
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->set('sortBy', 'newest');

        $packages = $component->get('filteredPackages');
        $this->assertEquals('New Package', $packages[0]['display_name']);
        $this->assertEquals('Old Package', $packages[1]['display_name']);
    }

    public function test_sorts_by_oldest_first(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'new', 'display_name' => 'New Package', 'summary' => 'New', 'category' => 'Tool', 'version' => '2.0.0', 'published_at' => '2026-12-15T00:00:00Z'],
                    ['key' => 'old', 'display_name' => 'Old Package', 'summary' => 'Old', 'category' => 'CMS', 'version' => '1.0.0', 'published_at' => '2026-12-01T00:00:00Z'],
                ],
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->set('sortBy', 'oldest');

        $packages = $component->get('filteredPackages');
        $this->assertEquals('Old Package', $packages[0]['display_name']);
        $this->assertEquals('New Package', $packages[1]['display_name']);
    }

    public function test_sort_combines_with_search_filter(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'published_at' => '2026-12-01T00:00:00Z'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0', 'published_at' => '2026-12-15T00:00:00Z'],
                    ['key' => 'php-tool', 'display_name' => 'PHP Tool', 'summary' => 'Tool', 'category' => 'Tool', 'version' => '1.0.0', 'published_at' => '2026-12-10T00:00:00Z'],
                ],
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->set('search', 'PHP')
            ->set('sortBy', 'newest');

        $packages = $component->get('filteredPackages');
        $this->assertCount(2, $packages);
        $this->assertEquals('Static PHP', $packages[0]['display_name']);
        $this->assertEquals('PHP Tool', $packages[1]['display_name']);
    }

    public function test_compatible_package_can_install(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        config(['store.url' => 'http://nonexistent.test', 'store.public_key' => '']);

        $component = Livewire::test(StoreBrowser::class);
        $compatible = $component->instance()->isCompatible(['min_panel_version' => '1.0.0', 'max_panel_version' => null]);

        $this->assertTrue($compatible);
    }

    public function test_incompatible_min_version_blocks_install(): void
    {
        config(['store.panel_version' => '1.0.0']);

        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        $component = Livewire::test(StoreBrowser::class);
        $compatible = $component->instance()->isCompatible(['min_panel_version' => '2.0.0', 'max_panel_version' => null]);

        $this->assertFalse($compatible);
        $warning = $component->instance()->compatibilityWarning(['min_panel_version' => '2.0.0', 'max_panel_version' => null]);
        $this->assertStringContainsString('Requires panel version 2.0.0', $warning);
    }

    public function test_incompatible_max_version_blocks_install(): void
    {
        config(['store.panel_version' => '3.0.0']);

        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        $component = Livewire::test(StoreBrowser::class);
        $compatible = $component->instance()->isCompatible(['min_panel_version' => '1.0.0', 'max_panel_version' => '2.0.0']);

        $this->assertFalse($compatible);
        $warning = $component->instance()->compatibilityWarning(['min_panel_version' => '1.0.0', 'max_panel_version' => '2.0.0']);
        $this->assertStringContainsString('Compatible up to panel version 2.0.0', $warning);
    }

    public function test_install_blocked_on_incompatible_version(): void
    {
        config(['store.panel_version' => '1.0.0']);

        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('install', 'wordpress', '6.7.0', str_repeat('a', 64), 'invalid-sig', '2.0.0', null)
            ->assertDispatched('notify');
    }

    public function test_author_filter_filters_packages(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'author_name' => 'Alice'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0', 'author_name' => 'Bob'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('author', 'Alice')
            ->assertSee('WordPress')
            ->assertDontSee('Static PHP');
    }

    public function test_author_filter_combines_with_search(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'author_name' => 'Alice'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0', 'author_name' => 'Alice'],
                    ['key' => 'php-tool', 'display_name' => 'PHP Tool', 'summary' => 'Tool', 'category' => 'Tool', 'version' => '1.0.0', 'author_name' => 'Bob'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('search', 'PHP')
            ->set('author', 'Alice')
            ->assertSee('Static PHP')
            ->assertDontSee('PHP Tool')
            ->assertDontSee('WordPress');
    }

    public function test_clearing_author_shows_all_packages(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'author_name' => 'Alice'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0', 'author_name' => 'Bob'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('author', 'Alice')
            ->set('author', '')
            ->assertSee('WordPress')
            ->assertSee('Static PHP');
    }

    public function test_search_filters_packages_by_tag(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'tags' => ['blog', 'cms']],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0', 'tags' => ['starter']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('search', 'blog')
            ->assertSee('WordPress')
            ->assertDontSee('Static PHP');
    }

    public function test_search_by_tag_no_match(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'tags' => ['blog', 'cms']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('search', 'nonexistent')
            ->assertSee('No packages match your search');
    }

    public function test_search_by_tag_combines_with_author_filter(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'author_name' => 'Alice', 'tags' => ['blog']],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0', 'author_name' => 'Bob', 'tags' => ['blog']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('search', 'blog')
            ->set('author', 'Alice')
            ->assertSee('WordPress')
            ->assertDontSee('Static PHP');
    }

    public function test_paid_only_filter(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'free-app', 'display_name' => 'Free App', 'summary' => 'Free', 'category' => 'Starter', 'version' => '1.0.0', 'is_free' => true, 'price' => 0],
                    ['key' => 'paid-app', 'display_name' => 'Paid App', 'summary' => 'Paid', 'category' => 'Starter', 'version' => '1.0.0', 'is_free' => false, 'price' => 19],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('paidOnly', true)
            ->assertSee('Paid App')
            ->assertDontSee('Free App');
    }

    public function test_paid_only_combined_with_search(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'free-app', 'display_name' => 'Free App', 'summary' => 'Free', 'category' => 'Starter', 'version' => '1.0.0', 'is_free' => true, 'price' => 0, 'tags' => ['notes']],
                    ['key' => 'paid-app', 'display_name' => 'Paid App', 'summary' => 'Paid', 'category' => 'Starter', 'version' => '1.0.0', 'is_free' => false, 'price' => 19, 'tags' => ['notes']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('paidOnly', true)
            ->set('search', 'notes')
            ->assertSee('Paid App')
            ->assertDontSee('Free App');
    }

    public function test_max_price_filter(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'cheap-app', 'display_name' => 'Cheap App', 'summary' => 'Cheap', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 5],
                    ['key' => 'expensive-app', 'display_name' => 'Expensive App', 'summary' => 'Expensive', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 25],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('maxPrice', 10)
            ->assertSee('Cheap App')
            ->assertDontSee('Expensive App');
    }

    public function test_max_price_combined_with_search(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'cheap-app', 'display_name' => 'Cheap App', 'summary' => 'Cheap', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 5, 'tags' => ['notes']],
                    ['key' => 'expensive-app', 'display_name' => 'Expensive App', 'summary' => 'Expensive', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 25, 'tags' => ['notes']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('maxPrice', 10)
            ->set('search', 'notes')
            ->assertSee('Cheap App')
            ->assertDontSee('Expensive App');
    }

    public function test_tag_filter(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'tagged-app', 'display_name' => 'Tagged App', 'summary' => 'Tagged', 'category' => 'Starter', 'version' => '1.0.0', 'tags' => ['blog']],
                    ['key' => 'other-app', 'display_name' => 'Other App', 'summary' => 'Other', 'category' => 'Starter', 'version' => '1.0.0', 'tags' => ['starter']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('tag', 'blog')
            ->assertSee('Tagged App')
            ->assertDontSee('Other App');
    }

    public function test_tag_combined_with_search(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'tagged-app', 'display_name' => 'Tagged App', 'summary' => 'Tagged', 'category' => 'Starter', 'version' => '1.0.0', 'tags' => ['blog'], 'author_name' => 'Alice'],
                    ['key' => 'other-app', 'display_name' => 'Other App', 'summary' => 'Other', 'category' => 'Starter', 'version' => '1.0.0', 'tags' => ['starter'], 'author_name' => 'Alice'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('tag', 'blog')
            ->set('search', 'Tagged')
            ->assertSee('Tagged App')
            ->assertDontSee('Other App');
    }

    public function test_license_filter(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'mit-app', 'display_name' => 'MIT App', 'summary' => 'MIT', 'category' => 'Starter', 'version' => '1.0.0', 'license' => 'MIT'],
                    ['key' => 'gpl-app', 'display_name' => 'GPL App', 'summary' => 'GPL', 'category' => 'Starter', 'version' => '1.0.0', 'license' => 'GPL'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('license', 'MIT')
            ->assertSee('MIT App')
            ->assertDontSee('GPL App');
    }

    public function test_license_combined_with_search(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'mit-app', 'display_name' => 'MIT App', 'summary' => 'MIT', 'category' => 'Starter', 'version' => '1.0.0', 'license' => 'MIT', 'tags' => ['notes']],
                    ['key' => 'gpl-app', 'display_name' => 'GPL App', 'summary' => 'GPL', 'category' => 'Starter', 'version' => '1.0.0', 'license' => 'GPL', 'tags' => ['notes']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('license', 'MIT')
            ->set('search', 'notes')
            ->assertSee('MIT App')
            ->assertDontSee('GPL App');
    }

    public function test_price_sort_desc(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'cheap-app', 'display_name' => 'Cheap App', 'summary' => 'Cheap', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 5],
                    ['key' => 'expensive-app', 'display_name' => 'Expensive App', 'summary' => 'Expensive', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 25],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('sortBy', 'price_desc')
            ->assertSeeInOrder(['Expensive App', 'Cheap App']);
    }

    public function test_price_sort_asc(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'cheap-app', 'display_name' => 'Cheap App', 'summary' => 'Cheap', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 5],
                    ['key' => 'expensive-app', 'display_name' => 'Expensive App', 'summary' => 'Expensive', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 25],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('sortBy', 'price_asc')
            ->assertSeeInOrder(['Cheap App', 'Expensive App']);
    }

    public function test_price_sort_combined_with_search(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'cheap-app', 'display_name' => 'Cheap App', 'summary' => 'Cheap', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 5, 'tags' => ['notes']],
                    ['key' => 'expensive-app', 'display_name' => 'Expensive App', 'summary' => 'Expensive', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 25, 'tags' => ['notes']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('sortBy', 'price_desc')
            ->set('search', 'notes')
            ->assertSeeInOrder(['Expensive App', 'Cheap App']);
    }

    public function test_min_price_filter(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'cheap-app', 'display_name' => 'Cheap App', 'summary' => 'Cheap', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 5],
                    ['key' => 'expensive-app', 'display_name' => 'Expensive App', 'summary' => 'Expensive', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 25],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('minPrice', 10)
            ->assertSee('Expensive App')
            ->assertDontSee('Cheap App');
    }

    public function test_min_price_combined_with_search(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'cheap-app', 'display_name' => 'Cheap App', 'summary' => 'Cheap', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 5, 'tags' => ['notes']],
                    ['key' => 'expensive-app', 'display_name' => 'Expensive App', 'summary' => 'Expensive', 'category' => 'Starter', 'version' => '1.0.0', 'price' => 25, 'tags' => ['notes']],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->set('minPrice', 10)
            ->set('search', 'notes')
            ->assertSee('Expensive App')
            ->assertDontSee('Cheap App');
    }

    public function test_detail_shows_dependencies(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
                'dependencies' => ['php', 'mysql'],
                'versions' => [],
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress');

        $component->assertSee('Dependencies')
            ->assertSee('php')
            ->assertSee('mysql');
    }

    public function test_detail_versions_sorted_newest_first(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
                'version' => '2.0.0',
                'versions' => [
                    ['version' => '1.0.0', 'published_at' => '2026-01-01T00:00:00Z'],
                    ['version' => '2.0.0', 'published_at' => '2026-06-01T00:00:00Z'],
                ],
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress');

        $html = $component->html();
        $posNew = strpos($html, '2.0.0');
        $posOld = strpos($html, '1.0.0');
        $this->assertTrue($posNew < $posOld, 'newest should appear first');
    }

    public function test_detail_missing_data_shows_empty_state(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress');

        $component->assertSee('No version history available');
    }

    public function test_detail_shows_release_notes_for_version_with_notes(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
                'version' => '2.0.0',
                'versions' => [
                    ['version' => '2.0.0', 'published_at' => '2026-06-01T00:00:00Z', 'notes' => 'Fixed a bug.'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress')
            ->assertSee('Fixed a bug.');
    }

    public function test_detail_shows_empty_state_for_version_without_notes(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
                'version' => '2.0.0',
                'versions' => [
                    ['version' => '2.0.0', 'published_at' => '2026-06-01T00:00:00Z'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress')
            ->assertSee('No release notes.');
    }

    public function test_detail_renders_screenshots_with_alt(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
                'screenshots' => ['https://example.com/shot1.png'],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress')
            ->assertSee('https://example.com/shot1.png')
            ->assertSee('WordPress');
    }

    public function test_detail_no_screenshots_shows_empty_state(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress')
            ->assertSee('No screenshots available.');
    }

    public function test_detail_ignores_non_https_screenshots(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
                'screenshots' => ['http://example.com/shot1.png'],
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress');

        $component->assertSee('No screenshots available.')
            ->assertDontSee('http://example.com/shot1.png');
    }

    public function test_detail_shows_license_author_and_links(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
                'license' => 'MIT',
                'author_name' => 'Alice',
                'documentation_url' => 'https://docs.example.com',
                'source_url' => 'https://github.com/example/wp',
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress')
            ->assertSee('MIT')
            ->assertSee('Alice')
            ->assertSee('https://docs.example.com')
            ->assertSee('https://github.com/example/wp');
    }

    public function test_detail_missing_meta_shows_empty_state(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress')
            ->assertSee('No license or author info.')
            ->assertSee('No links available.');
    }

    public function test_detail_http_links_not_rendered_as_link(): void
    {
        Http::fake([
            '*' => Http::response([
                'key' => 'wordpress',
                'display_name' => 'WordPress',
                'documentation_url' => 'http://docs.example.com',
            ], 200),
        ]);

        $component = Livewire::test(StoreBrowser::class)
            ->call('showDetail', 'wordpress');

        $html = $component->html();
        $this->assertStringNotContainsString('href="http://docs.example.com"', $html);
    }

    public function test_select_for_compare_shows_comparison(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('selectForCompare', 'wordpress')
            ->assertSee('Comparison')
            ->assertSee('WordPress');
    }

    public function test_select_second_package_adds_to_comparison(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                    ['key' => 'static-php', 'display_name' => 'Static PHP', 'summary' => 'Starter', 'category' => 'Starter', 'version' => '1.0.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('selectForCompare', 'wordpress')
            ->call('selectForCompare', 'static-php')
            ->assertSee('WordPress')
            ->assertSee('Static PHP');
    }

    public function test_clear_compare_empties_comparison(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('selectForCompare', 'wordpress')
            ->call('clearCompare')
            ->assertSee('No packages selected for comparison.');
    }

    public function test_install_confirmation_screen_shows(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0', 'license' => 'MIT'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('requestInstall', 'wordpress', '6.7.0', str_repeat('a', 64), 'sig', null, null)
            ->assertSee('Confirm install')
            ->assertSee('WordPress')
            ->assertSee('6.7.0');
    }

    public function test_cancel_install_does_not_install(): void
    {
        Http::fake([
            '*' => Http::response([
                'snapshot' => 12345,
                'packages' => [
                    ['key' => 'wordpress', 'display_name' => 'WordPress', 'summary' => 'CMS', 'category' => 'CMS', 'version' => '6.7.0'],
                ],
            ], 200),
        ]);

        Livewire::test(StoreBrowser::class)
            ->call('requestInstall', 'wordpress', '6.7.0', str_repeat('a', 64), 'sig', null, null)
            ->call('cancelInstall')
            ->assertDontSee('Confirm install');
    }

    public function test_confirm_install_dispatches_notify(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        config(['store.url' => 'http://nonexistent.test']);

        Livewire::test(StoreBrowser::class)
            ->call('requestInstall', 'wordpress', '6.7.0', str_repeat('a', 64), 'invalid-sig', null, null)
            ->call('confirmInstall')
            ->assertDispatched('notify');
    }
}
