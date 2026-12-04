<?php

namespace Tests\Feature;

use App\Models\CustomSiteTemplate;
use App\Models\Server;
use App\Models\User;
use App\Services\CustomSiteTemplateService;
use App\Services\DaemonService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class SiteTemplateApiTest extends TestCase
{
    private User $user;

    private array $headers;

    private DaemonService $daemon;

    /** @var array<string, string> */
    private array $daemonParams = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create();
        $this->user->assignRole('Super Admin');
        $this->headers = [
            'Authorization' => 'Bearer '.$this->user->createToken('site-template-test')->plainTextToken,
        ];

        $this->daemon = $this->createMock(DaemonService::class);
        $this->daemon->method('createSite')->willReturnCallback(function (array $params): bool {
            $this->daemonParams = $params;

            return true;
        });
        $this->app->instance(DaemonService::class, $this->daemon);
    }

    /**
     * @param  array<string, string>  $settings
     */
    private function saveTemplate(User $user, string $name, array $settings): CustomSiteTemplate
    {
        return app(CustomSiteTemplateService::class)->save($user->id, $name, $settings);
    }

    public function test_lists_starter_templates(): void
    {
        $this->withHeaders($this->headers)
            ->getJson('/api/sites/templates')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('templates.0.key', 'laravel')
            ->assertJsonPath('templates.0.name', 'Laravel')
            ->assertJsonPath('templates.0.settings.php', '8.4');
    }

    public function test_lists_only_the_current_user_saved_templates(): void
    {
        $own = $this->saveTemplate($this->user, 'My site', ['php' => '8.4', 'php_memory_limit' => '512M']);
        $other = $this->saveTemplate(User::factory()->create(), 'Other site', ['php' => '8.2']);

        $templates = $this->withHeaders($this->headers)
            ->getJson('/api/sites/templates')
            ->assertOk()
            ->json('templates');

        $keys = array_column($templates, 'key');
        $this->assertContains('custom:'.$own->id, $keys);
        $this->assertNotContains('custom:'.$other->id, $keys);
    }

    public function test_saves_a_named_template(): void
    {
        $response = $this->withHeaders($this->headers)
            ->postJson('/api/sites/templates', [
                'name' => 'Big site',
                'settings' => [
                    'php' => '8.4',
                    'php_memory_limit' => '512M',
                    'unknown' => 'ignored',
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('template.name', 'Big site')
            ->assertJsonPath('template.settings.php_memory_limit', '512M');

        $this->assertArrayNotHasKey('unknown', $response->json('template.settings'));
        $this->assertDatabaseHas('custom_site_templates', [
            'user_id' => $this->user->id,
            'name' => 'Big site',
        ]);
    }

    public function test_rejects_invalid_template_settings(): void
    {
        $this->withHeaders($this->headers)
            ->postJson('/api/sites/templates', [
                'name' => 'Broken',
                'settings' => ['php' => '9.9'],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame(0, CustomSiteTemplate::count());
    }

    public function test_rejects_a_duplicate_template_name(): void
    {
        $this->saveTemplate($this->user, 'Big site', ['php' => '8.4']);

        $this->withHeaders($this->headers)
            ->postJson('/api/sites/templates', [
                'name' => 'Big site',
                'settings' => ['php' => '8.3'],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame(1, CustomSiteTemplate::count());
    }

    public function test_deletes_only_the_current_user_saved_template(): void
    {
        $own = $this->saveTemplate($this->user, 'My site', ['php' => '8.4']);
        $other = $this->saveTemplate(User::factory()->create(), 'Other site', ['php' => '8.2']);

        $this->withHeaders($this->headers)
            ->deleteJson('/api/sites/templates/'.$other->id)
            ->assertNotFound()
            ->assertJsonPath('success', false);

        $this->withHeaders($this->headers)
            ->deleteJson('/api/sites/templates/'.$own->id)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('custom_site_templates', ['id' => $own->id]);
        $this->assertDatabaseHas('custom_site_templates', ['id' => $other->id]);
    }

    public function test_template_routes_need_a_token(): void
    {
        $this->getJson('/api/sites/templates')->assertUnauthorized();
        $this->postJson('/api/sites/templates', ['name' => 'x', 'settings' => ['php' => '8.4']])->assertUnauthorized();
    }

    public function test_creates_a_site_from_a_starter_template(): void
    {
        $server = Server::factory()->create();

        $this->withHeaders($this->headers)
            ->postJson('/api/sites', [
                'server_id' => $server->server_id,
                'domain' => 'starter.example.com',
                'template' => 'laravel',
            ])
            ->assertOk()
            ->assertJsonPath('domain', 'starter.example.com')
            ->assertJsonPath('php', '8.4');

        $this->assertSame('/public', $this->daemonParams['basepath']);
        $this->assertSame('512M', $this->daemonParams['php_memory_limit']);
        $this->assertSame('64M', $this->daemonParams['nginx_upload_limit']);
        $this->assertDatabaseHas('sites', [
            'domain' => 'starter.example.com',
            'php' => '8.4',
            'basepath' => '/public',
            'php_memory_limit' => '512M',
        ]);
    }

    public function test_creates_a_site_from_the_users_saved_template(): void
    {
        $server = Server::factory()->create();
        $template = $this->saveTemplate($this->user, 'My site', [
            'php' => '8.3',
            'basepath' => '/',
            'php_memory_limit' => '256M',
            'request_timeout' => '90',
        ]);

        $this->withHeaders($this->headers)
            ->postJson('/api/sites', [
                'server_id' => $server->server_id,
                'domain' => 'custom.example.com',
                'template' => 'custom:'.$template->id,
            ])
            ->assertOk()
            ->assertJsonPath('php', '8.3');

        $this->assertSame('/', $this->daemonParams['basepath']);
        $this->assertSame('256M', $this->daemonParams['php_memory_limit']);
        $this->assertSame('90', $this->daemonParams['nginx_request_timeout']);
        $this->assertDatabaseHas('sites', ['domain' => 'custom.example.com', 'php' => '8.3']);
    }

    public function test_submitted_values_win_over_the_template(): void
    {
        $server = Server::factory()->create();

        $this->withHeaders($this->headers)
            ->postJson('/api/sites', [
                'server_id' => $server->server_id,
                'domain' => 'override.example.com',
                'template' => 'static',
                'php' => '8.2',
                'basepath' => '/custom',
            ])
            ->assertOk()
            ->assertJsonPath('php', '8.2');

        $this->assertSame('/custom', $this->daemonParams['basepath']);
        $this->assertSame('128M', $this->daemonParams['php_memory_limit']);
    }

    public function test_rejects_an_unknown_template(): void
    {
        $server = Server::factory()->create();

        $this->withHeaders($this->headers)
            ->postJson('/api/sites', [
                'server_id' => $server->server_id,
                'domain' => 'unknown.example.com',
                'template' => 'does-not-exist',
            ])
            ->assertBadRequest()
            ->assertJsonPath('errors', 'Unknown site template.');

        $this->assertDatabaseMissing('sites', ['domain' => 'unknown.example.com']);
    }

    public function test_rejects_a_template_of_another_user(): void
    {
        $server = Server::factory()->create();
        $other = $this->saveTemplate(User::factory()->create(), 'Other site', ['php' => '8.2']);

        $this->withHeaders($this->headers)
            ->postJson('/api/sites', [
                'server_id' => $server->server_id,
                'domain' => 'foreign.example.com',
                'template' => 'custom:'.$other->id,
            ])
            ->assertBadRequest()
            ->assertJsonPath('errors', 'Unknown site template.');

        $this->assertDatabaseMissing('sites', ['domain' => 'foreign.example.com']);
    }
}
