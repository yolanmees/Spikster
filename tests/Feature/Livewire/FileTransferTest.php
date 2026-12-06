<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\FileTransfer;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\SiteFileTransferService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class FileTransferTest extends TestCase
{
    private string $base;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($this->user);

        $this->base = sys_get_temp_dir().'/spikster-file-panel-'.Str::random(8);
        File::makeDirectory($this->base, 0755, true);
        $this->app->instance(SiteFileTransferService::class, new SiteFileTransferService($this->base));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_copies_a_file_to_a_chosen_target_site(): void
    {
        [$source, $target] = $this->makeSites();
        $this->writeFile($source, 'photo.png', 'image bytes');

        Livewire::test(FileTransfer::class, ['site' => $source])
            ->set('targetSiteId', $target->site_id)
            ->set('sourcePath', 'photo.png')
            ->set('targetPath', 'photo.png')
            ->call('transfer', 'copy')
            ->assertSet('error', false)
            ->assertSee('File copied to');

        $this->assertSame('image bytes', file_get_contents($this->filePath($source, 'photo.png')));
        $this->assertSame('image bytes', file_get_contents($this->filePath($target, 'photo.png')));
    }

    public function test_moves_a_file_to_a_chosen_target_site(): void
    {
        [$source, $target] = $this->makeSites();
        $this->writeFile($source, 'note.txt', 'move me');

        Livewire::test(FileTransfer::class, ['site' => $source])
            ->set('targetSiteId', $target->site_id)
            ->set('sourcePath', 'note.txt')
            ->set('targetPath', 'archive/note.txt')
            ->call('transfer', 'move')
            ->assertSet('error', false)
            ->assertSee('File moved to');

        $this->assertFileDoesNotExist($this->filePath($source, 'note.txt'));
        $this->assertSame('move me', file_get_contents($this->filePath($target, 'archive/note.txt')));
    }

    public function test_targets_skip_the_source_and_the_panel_site(): void
    {
        [$source, $target] = $this->makeSites();
        $panel = Site::factory()->panel()->create([
            'username' => 'panelweb',
            'domain' => 'panel.test',
            'basepath' => '/public',
        ]);

        Livewire::test(FileTransfer::class, ['site' => $source])
            ->assertSee($target->domain)
            ->assertDontSeeHtml('value="'.$source->site_id.'"')
            ->assertDontSeeHtml('value="'.$panel->site_id.'"');
    }

    public function test_requires_all_fields(): void
    {
        [$source] = $this->makeSites();

        Livewire::test(FileTransfer::class, ['site' => $source])
            ->call('transfer', 'copy')
            ->assertSet('error', true)
            ->assertSee('Pick a target site');
    }

    public function test_rejects_a_target_site_without_rights(): void
    {
        [$source, $target] = $this->makeSites();
        $outsider = User::factory()->create();
        $this->actingAs($outsider);

        Livewire::test(FileTransfer::class, ['site' => $source])
            ->assertForbidden();
    }

    /** @return array{Site, Site} */
    private function makeSites(): array
    {
        $server = Server::factory()->create(['user_id' => $this->user->id]);
        $source = Site::factory()->create([
            'username' => 'sourceweb',
            'domain' => 'source.test',
            'basepath' => '/public',
            'server_id' => $server->id,
        ]);
        $target = Site::factory()->create([
            'username' => 'targetweb',
            'domain' => 'target.test',
            'basepath' => '/public',
            'server_id' => $server->id,
        ]);

        File::ensureDirectoryExists($this->filePath($source, ''), 0755, true);
        File::ensureDirectoryExists($this->filePath($target, ''), 0755, true);

        return [$source, $target];
    }

    private function filePath(Site $site, string $relative): string
    {
        return $this->base.'/'.$site->username.'/web/public/'.$relative;
    }

    private function writeFile(Site $site, string $relative, string $content): string
    {
        $path = $this->filePath($site, $relative);
        File::ensureDirectoryExists(dirname($path), 0755, true);
        file_put_contents($path, $content);

        return $path;
    }
}
