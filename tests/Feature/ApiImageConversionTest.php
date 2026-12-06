<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Services\ImageConversionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiImageConversionTest extends TestCase
{
    private string $base;

    private User $user;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is not available.');
        }

        $this->base = sys_get_temp_dir().'/spikster-image-api-'.Str::random(8);
        mkdir($this->base.'/web/public', 0755, true);

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->app->instance(ImageConversionService::class, new ImageConversionService($this->base));
        $this->user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$this->user->createToken('test')->plainTextToken];
    }

    protected function tearDown(): void
    {
        if (isset($this->base)) {
            File::deleteDirectory($this->base);
        }

        parent::tearDown();
    }

    public function test_converts_an_image_and_keeps_the_source(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('WebP output is not available.');
        }

        $site = $this->makeSite();
        $source = $this->makePng('photo.png');

        $this->postJson($this->url($site), [
            'pathName' => $source,
            'format' => 'webp',
        ], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Image converted: photo.webp')
            ->assertJsonPath('path', $this->base.'/web/public/photo.webp')
            ->assertJsonPath('format', 'webp');

        $this->assertSame('image/webp', mime_content_type($this->base.'/web/public/photo.webp'));
        $this->assertSame('image/png', mime_content_type($source));
    }

    public function test_reports_an_existing_target_without_overwriting_it(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('WebP output is not available.');
        }

        $site = $this->makeSite();
        $source = $this->makePng('logo.png');
        file_put_contents($this->base.'/web/public/logo.webp', 'keep me');

        $this->postJson($this->url($site), [
            'pathName' => $source,
            'format' => 'webp',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('keep me', file_get_contents($this->base.'/web/public/logo.webp'));
    }

    public function test_refuses_a_path_outside_the_site(): void
    {
        $site = $this->makeSite();
        $outside = $this->base.'/elsewhere/photo.png';
        mkdir(dirname($outside), 0755, true);
        file_put_contents($outside, 'not an image');

        $this->postJson($this->url($site), [
            'pathName' => $outside,
            'format' => 'webp',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertFileDoesNotExist($this->base.'/elsewhere/photo.webp');
    }

    public function test_rejects_an_unknown_format(): void
    {
        $site = $this->makeSite();

        $this->postJson($this->url($site), [
            'pathName' => $this->base.'/web/public/photo.png',
            'format' => 'svg',
        ], $this->headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors('format');
    }

    public function test_requires_authentication(): void
    {
        $site = $this->makeSite();

        $this->postJson($this->url($site), [
            'pathName' => $this->base.'/web/public/photo.png',
            'format' => 'webp',
        ])->assertStatus(401);
    }

    public function test_requires_the_manage_files_right(): void
    {
        $site = $this->makeSite();
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];

        $this->postJson($this->url($site), [
            'pathName' => $this->base.'/web/public/photo.png',
            'format' => 'webp',
        ], $headers)->assertStatus(403);
    }

    public function test_unknown_site_returns_not_found(): void
    {
        $this->postJson('/api/sites/site_missing/files/image-convert', [
            'pathName' => $this->base.'/web/public/photo.png',
            'format' => 'webp',
        ], $this->headers)->assertStatus(404);
    }

    private function makeSite(): Site
    {
        return Site::factory()->create([
            'username' => 'web',
            'domain' => 'public',
            'basepath' => null,
        ]);
    }

    private function url(Site $site): string
    {
        return '/api/sites/'.$site->site_id.'/files/image-convert';
    }

    private function makePng(string $name): string
    {
        $path = $this->base.'/web/public/'.$name;
        $image = imagecreatetruecolor(2, 2);
        $this->assertInstanceOf(GdImage::class, $image);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 60, 90));
        imagepng($image, $path);
        imagedestroy($image);

        return $path;
    }
}
