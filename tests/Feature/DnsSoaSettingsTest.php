<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsSoaSettingsTest extends TestCase
{
    public function test_soa_settings_can_be_saved_and_cleared(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('domain.soa.update', $domain->domain_id), [
                'soa_primary_ns' => 'ns5.example.net.',
                'soa_hostmaster' => 'admin@example.net',
                'soa_refresh' => 7200,
                'soa_retry' => 900,
                'soa_expire' => 1209600,
                'soa_minimum' => 600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $saved = $domain->fresh();
        $this->assertSame('ns5.example.net.', $saved->soa_primary_ns);
        $this->assertSame('admin@example.net', $saved->soa_hostmaster);
        $this->assertSame(7200, $saved->soa_refresh);
        $this->assertSame(900, $saved->soa_retry);
        $this->assertSame(1209600, $saved->soa_expire);
        $this->assertSame(600, $saved->soa_minimum);

        $this->actingAs($user)
            ->put(route('domain.soa.update', $domain->domain_id), [
                'soa_primary_ns' => '',
                'soa_hostmaster' => '',
                'soa_refresh' => '',
                'soa_retry' => '',
                'soa_expire' => '',
                'soa_minimum' => '',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertNull($domain->fresh()->soa_primary_ns);
        $this->assertNull($domain->fresh()->soa_refresh);
    }

    public function test_soa_settings_are_validated(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->put(route('domain.soa.update', $domain->domain_id), [
                'soa_primary_ns' => '-bad-',
                'soa_refresh' => 30,
            ])
            ->assertSessionHasErrors(['soa_primary_ns', 'soa_refresh']);

        $this->assertNull($domain->fresh()->soa_primary_ns);
        $this->assertNull($domain->fresh()->soa_refresh);
    }

    public function test_saving_soa_settings_syncs_the_zone(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create([
            'soa_refresh' => 7200,
        ]);

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->once())
            ->method('updateSoa')
            ->with($domain->domain, $this->callback(function (array $settings) use ($domain): bool {
                return $settings['refresh'] === 7200
                    && $settings['primary_ns'] === 'ns1.'.$domain->domain.'.';
            }))
            ->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->put(route('domain.soa.update', $domain->domain_id), ['soa_refresh' => 7200])
            ->assertSessionHas('success', 'SOA settings saved and zone updated.');
    }

    public function test_domain_page_shows_soa_settings(): void
    {
        $domain = Domain::factory()->forSite(Site::factory()->create())->create([
            'soa_primary_ns' => 'ns5.example.net.',
            'soa_refresh' => 7200,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('SOA settings')
            ->assertSee('ns5.example.net.', false)
            ->assertSee('7200');
    }
}
