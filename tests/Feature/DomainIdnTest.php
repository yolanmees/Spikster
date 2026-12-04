<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Server;
use App\Models\User;
use Tests\TestCase;

class DomainIdnTest extends TestCase
{
    public function test_unicode_domain_can_be_added_from_the_panel(): void
    {
        $server = Server::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.store'), [
                'domain' => 'münchen.de',
                'server_id' => $server->server_id,
            ])
            ->assertRedirect(route('domain.list'))
            ->assertSessionHas('success');

        $domain = Domain::query()->where('domain', 'xn--mnchen-3ya.de')->firstOrFail();

        $this->actingAs(User::factory()->create())
            ->get(route('domain.list'))
            ->assertOk()
            ->assertSee('münchen.de');

        $this->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('münchen.de');
    }

    public function test_invalid_domain_from_the_panel_is_not_saved(): void
    {
        $server = Server::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.store'), [
                'domain' => 'not a domain',
                'server_id' => $server->server_id,
            ])
            ->assertRedirect(route('domain.list'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('domains', ['domain' => 'not a domain']);
    }
}
