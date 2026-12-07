<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DomainService;
use Tests\TestCase;

class DomainPurposeTest extends TestCase
{
    public function test_purpose_can_be_changed_from_the_domain_page(): void
    {
        $site = Site::factory()->create();
        $domain = Domain::factory()->forSite($site)->create(['domain' => 'purpose.test']);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'email'])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success');

        $fresh = $domain->fresh();
        $this->assertSame(DomainService::PURPOSE_EMAIL, $fresh->purpose);
        $this->assertNull($fresh->site_id);
    }

    public function test_domain_page_shows_the_purpose_form(): void
    {
        $domain = Domain::factory()->create(['domain' => 'form.test']);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Domain purpose')
            ->assertSee('Email only')
            ->assertSee('DNS only')
            ->assertSee(route('domain.purpose.update', $domain->domain_id), false);
    }

    public function test_invalid_purpose_is_rejected(): void
    {
        $domain = Domain::factory()->create(['domain' => 'invalid-purpose.test']);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', $domain->domain_id), ['purpose' => 'mail'])
            ->assertSessionHasErrors('purpose');

        $this->assertSame(DomainService::PURPOSE_WEB, $domain->fresh()->purpose);
    }

    public function test_purpose_update_on_unknown_domain_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('domain.purpose.update', 'missing-domain-id'), ['purpose' => 'dns'])
            ->assertNotFound();
    }
}
