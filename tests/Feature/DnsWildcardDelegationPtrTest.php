<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use Tests\TestCase;

class DnsWildcardDelegationPtrTest extends TestCase
{
    private function domain(): Domain
    {
        return Domain::factory()->forSite(Site::factory()->create())->create();
    }

    private function fakeDns(): void
    {
        $dns = $this->createMock(DnsService::class);
        $dns->method('addRecord')->willReturn('{"code":0}');
        $dns->method('deleteRecord')->willReturn('{"code":0}');
        $this->app->instance(DnsService::class, $dns);
    }

    public function test_wildcard_record_can_be_created_from_panel(): void
    {
        $domain = $this->domain();
        $this->fakeDns();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => '*.'.$domain->domain,
                'type' => 'A',
                'value' => '192.0.2.10',
                'ttl' => 3600,
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => '*.'.$domain->domain,
            'type' => 'A',
            'value' => '192.0.2.10',
        ]);
    }

    public function test_short_wildcard_name_is_accepted(): void
    {
        $domain = $this->domain();
        $this->fakeDns();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => '*',
                'type' => 'A',
                'value' => '192.0.2.11',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => '*',
        ]);
    }

    public function test_ptr_record_can_be_created_from_panel(): void
    {
        $domain = $this->domain();
        $this->fakeDns();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => '10.2.0.192.in-addr.arpa',
                'type' => 'PTR',
                'value' => 'mail.'.$domain->domain.'.',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => '10.2.0.192.in-addr.arpa',
            'type' => 'PTR',
            'value' => 'mail.'.$domain->domain.'.',
        ]);
    }

    public function test_ns_delegation_with_ds_record_can_be_created(): void
    {
        $domain = $this->domain();
        $this->fakeDns();

        $user = User::factory()->create();
        $this->actingAs($user)
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'sub.'.$domain->domain,
                'type' => 'NS',
                'value' => 'ns1.'.$domain->domain.'.',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->actingAs($user)
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'sub.'.$domain->domain,
                'type' => 'DS',
                'value' => '12345 8 2 '.str_repeat('ab', 32),
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id));

        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => 'sub.'.$domain->domain,
            'type' => 'NS',
        ]);
        $this->assertDatabaseHas('dns_records', [
            'domain_id' => $domain->domain_id,
            'zone' => 'sub.'.$domain->domain,
            'type' => 'DS',
        ]);
    }

    public function test_delegation_conflicts_with_address_record(): void
    {
        $domain = $this->domain();
        $this->fakeDns();

        DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'zone' => 'sub',
            'type' => 'A',
            'value' => '192.0.2.20',
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'sub.'.$domain->domain,
                'type' => 'NS',
                'value' => 'ns1.'.$domain->domain.'.',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('dns_records', [
            'domain_id' => $domain->domain_id,
            'type' => 'NS',
        ]);
    }

    public function test_invalid_host_is_rejected(): void
    {
        $domain = $this->domain();
        $this->fakeDns();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.create', $domain->domain_id), [
                'zone' => 'bad..name',
                'type' => 'A',
                'value' => '192.0.2.30',
            ])
            ->assertSessionHasErrors('zone');

        $this->assertDatabaseMissing('dns_records', [
            'domain_id' => $domain->domain_id,
        ]);
    }

    public function test_ds_value_validation_in_dns_service(): void
    {
        $service = new DnsService(sys_get_temp_dir());

        try {
            $service->addRecord('example.test', '@', 'DS', '12345 8 2 abc', 3600);
            $this->fail('An odd length DS digest must be rejected.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('hex characters', $e->getMessage());
        }
    }
}
