<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use App\Services\DomainService;
use Tests\TestCase;

class DomainAliasSslTest extends TestCase
{
    public function test_web_alias_can_be_secured_from_the_domain_page(): void
    {
        $site = Site::factory()->create(['domain' => 'alias-site.test']);
        $domain = Domain::factory()->forSite($site)->create([
            'domain' => 'secure.test',
            'purpose' => DomainService::PURPOSE_WEB,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('enableAliasSSL')
            ->with('secure.test')
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.alias.secure', $domain->domain_id))
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success');
    }

    public function test_daemon_failure_reports_an_error(): void
    {
        $site = Site::factory()->create();
        $domain = Domain::factory()->forSite($site)->create(['domain' => 'failed.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('enableAliasSSL')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.alias.secure', $domain->domain_id))
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error');
    }

    public function test_primary_domain_cannot_be_secured_as_alias(): void
    {
        $site = Site::factory()->create();
        $domain = Domain::factory()->forSite($site)->primary()->create(['domain' => 'primary.test']);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('enableAliasSSL');
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.alias.secure', $domain->domain_id))
            ->assertSessionHas('error');
    }

    public function test_email_only_alias_cannot_be_secured(): void
    {
        $site = Site::factory()->create();
        $domain = Domain::factory()->create([
            'domain' => 'mail.test',
            'purpose' => DomainService::PURPOSE_EMAIL,
            'site_id' => $site->site_id,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('enableAliasSSL');
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.alias.secure', $domain->domain_id))
            ->assertSessionHas('error');
    }

    public function test_domain_page_shows_secure_action_for_web_aliases_only(): void
    {
        $site = Site::factory()->create();
        $alias = Domain::factory()->forSite($site)->create(['domain' => 'visible.test']);
        $primary = Domain::factory()->forSite($site)->primary()->create(['domain' => 'hidden.test']);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $alias->domain_id))
            ->assertOk()
            ->assertSee('Alias SSL')
            ->assertSee(route('domain.alias.secure', $alias->domain_id), false);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $primary->domain_id))
            ->assertOk()
            ->assertDontSee('Alias SSL');
    }

    public function test_wildcard_alias_cannot_be_secured_here(): void
    {
        $site = Site::factory()->create();
        $domain = Domain::factory()->forSite($site)->create([
            'domain' => '*.wildcard.test',
            'purpose' => DomainService::PURPOSE_WEB,
        ]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('enableAliasSSL');
        $this->app->instance(DaemonService::class, $daemon);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.alias.secure', $domain->domain_id))
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error');
    }

    public function test_domain_page_hides_secure_action_for_wildcard_alias(): void
    {
        $site = Site::factory()->create();
        $alias = Domain::factory()->forSite($site)->create([
            'domain' => '*.wildcard.test',
            'purpose' => DomainService::PURPOSE_WEB,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $alias->domain_id))
            ->assertOk()
            ->assertDontSee('Alias SSL');
    }

    public function test_unknown_domain_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('domain.alias.secure', 'missing-domain-id'))
            ->assertNotFound();
    }
}
