<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\SiteFileTransferService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiSiteFileTransferTest extends TestCase
{
    private string $base;

    private User $user;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$this->user->createToken('test')->plainTextToken];

        $this->base = sys_get_temp_dir().'/spikster-file-transfer-'.Str::random(8);
        File::makeDirectory($this->base, 0755, true);
        $this->app->instance(SiteFileTransferService::class, new SiteFileTransferService($this->base));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_copies_a_file_between_two_sites(): void
    {
        [$source, $target] = $this->makeSites();
        $from = $this->writeFile($source, 'photo.png', 'image bytes');

        $this->postJson($this->url($source, 'copy-to-site'), [
            'target_site_id' => $target->site_id,
            'source_path' => 'photo.png',
            'target_path' => 'photo.png',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'File copied to the target site.');

        $this->assertSame('image bytes', file_get_contents($from));
        $this->assertSame('image bytes', file_get_contents($this->filePath($target, 'photo.png')));
    }

    public function test_moves_a_file_between_two_sites(): void
    {
        [$source, $target] = $this->makeSites();
        $from = $this->writeFile($source, 'note.txt', 'move me');

        $this->postJson($this->url($source, 'move-to-site'), [
            'target_site_id' => $target->site_id,
            'source_path' => 'note.txt',
            'target_path' => 'archive/note.txt',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'File moved to the target site.');

        $this->assertFileDoesNotExist($from);
        $this->assertSame('move me', file_get_contents($this->filePath($target, 'archive/note.txt')));
    }

    public function test_refuses_to_overwrite_an_existing_target(): void
    {
        [$source, $target] = $this->makeSites();
        $from = $this->writeFile($source, 'photo.png', 'new');
        $to = $this->writeFile($target, 'photo.png', 'keep me');

        $this->postJson($this->url($source, 'copy-to-site'), [
            'target_site_id' => $target->site_id,
            'source_path' => 'photo.png',
            'target_path' => 'photo.png',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('new', file_get_contents($from));
        $this->assertSame('keep me', file_get_contents($to));
    }

    public function test_refuses_a_source_path_outside_the_site(): void
    {
        [$source, $target] = $this->makeSites();

        $this->postJson($this->url($source, 'copy-to-site'), [
            'target_site_id' => $target->site_id,
            'source_path' => '../secret.txt',
            'target_path' => 'secret.txt',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertFileDoesNotExist($this->filePath($target, 'secret.txt'));
    }

    public function test_refuses_a_target_path_outside_the_site(): void
    {
        [$source, $target] = $this->makeSites();
        $this->writeFile($source, 'photo.png', 'image bytes');

        $this->postJson($this->url($source, 'copy-to-site'), [
            'target_site_id' => $target->site_id,
            'source_path' => 'photo.png',
            'target_path' => '../photo.png',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_refuses_the_same_site_as_source_and_target(): void
    {
        [$source] = $this->makeSites();
        $this->writeFile($source, 'photo.png', 'image bytes');

        $this->postJson($this->url($source, 'copy-to-site'), [
            'target_site_id' => $source->site_id,
            'source_path' => 'photo.png',
            'target_path' => 'copy.png',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertFileDoesNotExist($this->filePath($source, 'copy.png'));
    }

    public function test_requires_authentication(): void
    {
        [$source, $target] = $this->makeSites();

        $this->postJson($this->url($source, 'copy-to-site'), [
            'target_site_id' => $target->site_id,
            'source_path' => 'photo.png',
            'target_path' => 'photo.png',
        ])->assertStatus(401);
    }

    public function test_requires_the_manage_files_right_on_both_sites(): void
    {
        [$source, $target] = $this->makeSites();
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->postJson($this->url($source, 'copy-to-site'), [
            'target_site_id' => $target->site_id,
            'source_path' => 'photo.png',
            'target_path' => 'photo.png',
        ], $headers)->assertStatus(403);
    }

    public function test_unknown_source_site_returns_not_found(): void
    {
        $this->postJson('/api/sites/site_missing/files/copy-to-site', [
            'target_site_id' => 'site_missing_too',
            'source_path' => 'photo.png',
            'target_path' => 'photo.png',
        ], $this->headers)->assertStatus(404);
    }

    public function test_swagger_spec_has_both_transfer_paths(): void
    {
        $spec = json_decode((string) file_get_contents(base_path('storage/api-docs/swagger.json')), true);

        $this->assertArrayHasKey('/sites/{site_id}/files/copy-to-site', $spec['paths']);
        $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/files/copy-to-site']);
        $this->assertArrayHasKey('/sites/{site_id}/files/move-to-site', $spec['paths']);
        $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/files/move-to-site']);
    }

    /** @return array{Site, Site} */
    private function makeSites(): array
    {
        $source = Site::factory()->create(['username' => 'sourceweb', 'domain' => 'example.test', 'basepath' => '/public']);
        $target = Site::factory()->create(['username' => 'targetweb', 'domain' => 'example.test', 'basepath' => '/public']);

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

    private function url(Site $site, string $action): string
    {
        return '/api/sites/'.$site->site_id.'/files/'.$action;
    }
}
