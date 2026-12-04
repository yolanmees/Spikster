<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DomainAvailabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_available_name_is_shown_on_the_domain_list(): void
    {
        Http::fake([
            'https://rdap.org/domain/free-name.example' => Http::response('{}', 404),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.availability.check'), ['domain' => 'free-name.example'])
            ->assertRedirect(route('domain.list'))
            ->assertSessionHas('availability.status', 'available');

        $this->get(route('domain.list'))
            ->assertOk()
            ->assertSee('free-name.example')
            ->assertSee('Looks free');
    }

    public function test_registered_name_is_shown_on_the_domain_list(): void
    {
        Http::fake([
            'https://rdap.org/domain/taken.example' => Http::response('{}', 200),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.availability.check'), ['domain' => 'taken.example'])
            ->assertRedirect(route('domain.list'));

        $this->get(route('domain.list'))
            ->assertOk()
            ->assertSee('Registered');
    }

    public function test_invalid_name_is_rejected_without_a_lookup(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('domain.availability.check'), ['domain' => 'localhost'])
            ->assertRedirect(route('domain.list'))
            ->assertSessionHasErrors('domain');

        Http::assertNothingSent();
    }
}
