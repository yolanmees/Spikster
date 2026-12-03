<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsPropagationTest extends TestCase
{
    public function test_propagation_results_are_shown_on_the_domain_page(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('checkPropagation')
            ->with($domain->domain, 'A')
            ->willReturn($this->checkResult($domain->domain, 'A', ['203.0.113.10'], true));
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.check', $domain->domain_id), ['type' => 'A'])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertViewHas('propagation', fn ($data) => $data['propagated'] === true)
            ->assertSee('203.0.113.10')
            ->assertSee('Propagated');
    }

    public function test_subdomain_and_record_type_are_passed_to_the_check(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $name = 'www.'.$domain->domain;

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('checkPropagation')
            ->with($name, 'MX')
            ->willReturn($this->checkResult($name, 'MX', [], false));
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.check', $domain->domain_id), ['type' => 'MX', 'name' => $name])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee($name)
            ->assertSee('Not propagated yet')
            ->assertSee('None');
    }

    public function test_name_outside_the_domain_is_rejected(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('checkPropagation');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.check', $domain->domain_id), [
                'type' => 'A',
                'name' => 'other.example.com',
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_unsupported_record_type_is_rejected(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('checkPropagation');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.check', $domain->domain_id), ['type' => 'CNAME'])
            ->assertSessionHasErrors('type');
    }

    public function test_check_on_unknown_domain_returns_not_found(): void
    {
        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('checkPropagation');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.check', 'missing-domain-id'), ['type' => 'A'])
            ->assertNotFound();
    }

    private function checkResult(string $name, string $type, array $records, bool $propagated): array
    {
        $resolvers = [];
        foreach (['8.8.8.8', '1.1.1.1', '9.9.9.9'] as $resolver) {
            $resolvers[$resolver] = [
                'resolver' => $resolver,
                'records' => $records,
                'reachable' => true,
            ];
        }

        return [
            'domain' => $name,
            'type' => $type,
            'resolvers' => $resolvers,
            'propagated' => $propagated,
        ];
    }
}
