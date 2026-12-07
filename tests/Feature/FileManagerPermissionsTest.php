<?php

namespace Tests\Feature;

use App\Services\FileManager;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\TestCase;

class FileManagerPermissionsTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/spikster-fm-perm-feature-'.bin2hex(random_bytes(6));
        mkdir($this->base.'/web', 0777, true);
        file_put_contents($this->base.'/web/index.php', 'hello');
        chmod($this->base.'/web/index.php', 0600);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_permission_form_changes_the_file_mode(): void
    {
        $this->app->instance(FileManager::class, new FileManager($this->base));

        $this->actingAsUser()->post(route('files.permissions'), [
            'pathName' => $this->base.'/web/index.php',
            'mode' => '644',
        ])->assertRedirect();

        $this->assertSame('644', FileManager::permissionsFor($this->base.'/web/index.php'));
        $this->assertSame('Permissions set to 644.', session('success'));
    }

    public function test_invalid_mode_is_a_validation_error(): void
    {
        $this->app->instance(FileManager::class, new FileManager($this->base));

        $this->actingAsUser()->post(route('files.permissions'), [
            'pathName' => $this->base.'/web/index.php',
            'mode' => '0777',
        ])->assertSessionHasErrors('mode');

        $this->assertSame('600', FileManager::permissionsFor($this->base.'/web/index.php'));
    }

    public function test_outside_path_is_forbidden(): void
    {
        $this->app->instance(FileManager::class, new FileManager($this->base));

        $this->actingAsUser()->post(route('files.permissions'), [
            'pathName' => '/etc/passwd',
            'mode' => '644',
        ])->assertForbidden();
    }

    public function test_file_list_shows_permissions_and_menu_item(): void
    {
        $manager = Mockery::mock(FileManager::class);
        $manager->shouldReceive('fetchServerContents')
            ->once()
            ->andReturn([
                'pathContents' => collect([[
                    'filename' => 'index.php',
                    'size' => 5,
                    'pathName' => $this->base.'/web/index.php',
                    'last_modified' => 'Jan 01, 2026',
                    'type' => 'file',
                    'hidden' => false,
                    'mtime' => 0,
                    'permissions' => '600',
                ]]),
                'params' => null,
                'path' => '',
                'queryPath' => '',
                'headers' => [],
            ]);
        $this->app->instance(FileManager::class, $manager);

        $this->actingAsUser()->get('/files')
            ->assertOk()
            ->assertSee('Permissions')
            ->assertSee('>600<', false);
    }
}
