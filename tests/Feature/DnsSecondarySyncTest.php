<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsSecondaryService;
use InvalidArgumentException;
use Tests\TestCase;

class DnsSecondarySyncTest extends TestCase
{
    public function test_secondary_dns_form_is_available_on_the_domain_page(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $this->app->instance(DnsSecondaryService::class, $this->secondaryService());

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Secondary DNS')
            ->assertSee('Secondary server IPs, one per line')
            ->assertSee('Generate secondary config');
    }

    public function test_generated_config_is_shown_after_save(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $service = $this->createMock(DnsSecondaryService::class);
        $service->expects($this->once())
            ->method('configure')
            ->with($domain->domain, ['192.0.2.10', '192.0.2.11'], '192.0.2.1')
            ->willReturn($this->configuration($domain->domain));
        $service->method('status')->willReturn($this->configuration($domain->domain));
        $this->app->instance(DnsSecondaryService::class, $service);

        $response = $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.secondary', $domain->domain_id), [
                'secondaries' => "192.0.2.10\n192.0.2.11",
                'primary_ip' => '192.0.2.1',
            ]);

        $response->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success');

        $this->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Configured')
            ->assertSee('allow-transfer', false)
            ->assertSee('type slave;', false)
            ->assertSee('tsig-example-com');
    }

    public function test_invalid_addresses_are_reported_to_the_user(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $service = $this->createMock(DnsSecondaryService::class);
        $service->method('configure')
            ->willThrowException(new InvalidArgumentException('Secondary server must be an IP address.'));
        $service->method('status')->willReturn(null);
        $this->app->instance(DnsSecondaryService::class, $service);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.secondary', $domain->domain_id), [
                'secondaries' => 'not-an-ip',
                'primary_ip' => '192.0.2.1',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHasErrors('secondaries');
    }

    public function test_service_failure_is_reported_to_the_user(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $service = $this->createMock(DnsSecondaryService::class);
        $service->method('configure')
            ->willThrowException(new \RuntimeException('Could not write key file.'));
        $this->app->instance(DnsSecondaryService::class, $service);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.secondary', $domain->domain_id), [
                'secondaries' => '192.0.2.10',
                'primary_ip' => '192.0.2.1',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error', 'Failed to generate secondary DNS config: Could not write key file.');
    }

    public function test_unknown_domain_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.secondary', 'missing-domain-id'), [
                'secondaries' => '192.0.2.10',
                'primary_ip' => '192.0.2.1',
            ])
            ->assertNotFound();
    }

    private function secondaryService(): DnsSecondaryService
    {
        $service = $this->createMock(DnsSecondaryService::class);
        $service->method('status')->willReturn(null);

        return $service;
    }

    private function configuration(string $zone): array
    {
        return [
            'zone' => $zone,
            'key_name' => 'tsig-example-com',
            'secret' => 'c2VjcmV0',
            'secondaries' => ['192.0.2.10', '192.0.2.11'],
            'primary_ip' => '192.0.2.1',
            'master_config' => "key \"tsig-example-com\" {\n    algorithm hmac-sha256;\n};\nallow-transfer { key \"tsig-example-com\"; };\n",
            'secondary_config' => "key \"tsig-example-com\" {\n    algorithm hmac-sha256;\n};\ntype slave;\n",
        ];
    }
}
