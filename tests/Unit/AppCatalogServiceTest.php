<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Models\Site;
use App\Services\AppCatalogService;
use App\Services\SiteService;
use App\Services\SiteTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Modules\WordPress\Services\WordPressInstallationService;
use RuntimeException;
use Tests\TestCase;

class AppCatalogServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(SiteService $sites, WordPressInstallationService $wordpress): AppCatalogService
    {
        return new AppCatalogService(new SiteTemplateService, $sites, $wordpress);
    }

    public function test_lists_only_valid_curated_apps(): void
    {
        config()->set('app-catalog.apps', [
            'good' => [
                'name' => 'Good',
                'description' => 'A known app.',
                'category' => 'CMS',
                'site_template' => 'wordpress',
                'installer' => 'wordpress',
            ],
            'bad key' => [
                'name' => 'Bad',
                'site_template' => 'wordpress',
                'installer' => 'wordpress',
            ],
            'unknown-template' => [
                'name' => 'Bad',
                'site_template' => 'missing',
                'installer' => 'none',
            ],
            'unknown-installer' => [
                'name' => 'Bad',
                'site_template' => 'static',
                'installer' => 'curl',
            ],
        ]);

        $sites = $this->createMock(SiteService::class);
        $wordpress = $this->createMock(WordPressInstallationService::class);

        $apps = $this->service($sites, $wordpress)->apps();

        $this->assertSame(['good'], array_column($apps, 'key'));
        $this->assertSame('A known app.', $apps[0]['description']);
    }

    public function test_installs_wordpress_with_template_settings_and_admin_details(): void
    {
        $server = Server::factory()->create(['status' => 1]);
        $site = Site::factory()->make([
            'domain' => 'blog.example.test',
            'username' => 'webuser',
        ]);

        $sites = $this->createMock(SiteService::class);
        $sites->expects($this->once())
            ->method('createSite')
            ->with($this->callback(function (array $data) use ($server): bool {
                return $data['server_id'] === $server->id
                    && $data['domain'] === 'blog.example.test'
                    && $data['php'] === '8.3'
                    && $data['basepath'] === '/'
                    && $data['php_memory_limit'] === '256M';
            }))
            ->willReturn($site);
        $sites->expects($this->never())->method('deleteSite');

        $wordpress = $this->createMock(WordPressInstallationService::class);
        $wordpress->expects($this->once())
            ->method('install')
            ->with($this->callback(function (array $data) use ($site): bool {
                return $data['site_id'] === $site->site_id
                    && $data['path'] === '/'
                    && $data['url'] === 'https://blog.example.test'
                    && $data['username'] === 'admin'
                    && $data['password'] === 'secret123'
                    && $data['admin_email'] === 'admin@example.test';
            }))
            ->willReturn(['success' => true]);

        $result = $this->service($sites, $wordpress)->install('wordpress', [
            'server_id' => $server->server_id,
            'domain' => 'Blog.Example.Test',
            'admin_user' => 'admin',
            'admin_password' => 'secret123',
            'admin_email' => 'admin@example.test',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('blog.example.test', $result['domain']);
        $this->assertSame($site->site_id, $result['site_id']);
    }

    public function test_failed_app_install_removes_the_fresh_site(): void
    {
        $server = Server::factory()->create(['status' => 1]);
        $site = Site::factory()->make(['domain' => 'blog.example.test']);

        $sites = $this->createMock(SiteService::class);
        $sites->method('createSite')->willReturn($site);
        $sites->expects($this->once())->method('deleteSite')->with($site);

        $wordpress = $this->createMock(WordPressInstallationService::class);
        $wordpress->method('install')->willReturn(['success' => false, 'message' => 'Install failed']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Install failed');

        $this->service($sites, $wordpress)->install('wordpress', [
            'server_id' => (string) $server->id,
            'domain' => 'blog.example.test',
            'admin_user' => 'admin',
            'admin_password' => 'secret123',
            'admin_email' => 'admin@example.test',
        ]);
    }

    public function test_static_app_does_not_call_the_wordpress_installer(): void
    {
        $server = Server::factory()->create(['status' => 1]);
        $site = Site::factory()->make(['domain' => 'hello.example.test']);

        $sites = $this->createMock(SiteService::class);
        $sites->expects($this->once())
            ->method('createSite')
            ->with($this->callback(fn (array $data): bool => $data['php'] === '8.4' && $data['basepath'] === '/'))
            ->willReturn($site);

        $wordpress = $this->createMock(WordPressInstallationService::class);
        $wordpress->expects($this->never())->method('install');

        $result = $this->service($sites, $wordpress)->install('static-php', [
            'server_id' => (string) $server->id,
            'domain' => 'hello.example.test',
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('static-php', $result['app']);
    }

    public function test_rejects_unknown_app_and_taken_domain(): void
    {
        $server = Server::factory()->create(['status' => 1]);
        Site::factory()->create(['domain' => 'taken.example.test']);

        $sites = $this->createMock(SiteService::class);
        $sites->expects($this->never())->method('createSite');
        $wordpress = $this->createMock(WordPressInstallationService::class);
        $service = $this->service($sites, $wordpress);

        try {
            $service->install('missing', ['server_id' => (string) $server->id, 'domain' => 'new.example.test']);
            $this->fail('Expected an unknown app exception');
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already in use');
        $service->install('static-php', ['server_id' => (string) $server->id, 'domain' => 'taken.example.test']);
    }
}
