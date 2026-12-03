<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\User;
use Tests\TestCase;

class DomainExpiryTest extends TestCase
{
    public function test_expiry_date_can_be_saved_and_shown_on_the_domain_page(): void
    {
        $domain = Domain::factory()->create(['domain' => 'expires.test']);
        $date = now()->addDays(9)->toDateString();

        $this->actingAs(User::factory()->create())
            ->put(route('domain.expiry.update', $domain->domain_id), ['expires_at' => $date])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertSame($date, $domain->fresh()->expires_at->toDateString());

        $this->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Domain expiry')
            ->assertSee($date)
            ->assertSee('Expires soon');
    }

    public function test_expiry_date_can_be_cleared(): void
    {
        $domain = Domain::factory()->create([
            'domain' => 'clear.test',
            'expires_at' => now()->addDays(9)->toDateString(),
        ]);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.expiry.update', $domain->domain_id), ['expires_at' => ''])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertNull($domain->fresh()->expires_at);
    }

    public function test_invalid_expiry_date_is_rejected(): void
    {
        $domain = Domain::factory()->create(['domain' => 'invalid.test']);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.expiry.update', $domain->domain_id), ['expires_at' => 'not-a-date'])
            ->assertSessionHasErrors('expires_at');

        $this->assertNull($domain->fresh()->expires_at);
    }

    public function test_expiry_update_on_unknown_domain_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->put(route('domain.expiry.update', 'missing-domain-id'), ['expires_at' => now()->toDateString()])
            ->assertNotFound();
    }
}
