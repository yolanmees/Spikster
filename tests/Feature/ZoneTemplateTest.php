<?php

namespace Tests\Feature;

use App\Models\DnsRecord;
use App\Models\DnsZoneTemplate;
use App\Models\Domain;
use App\Models\Site;
use App\Models\User;
use App\Services\DnsService;
use App\Services\ZoneTemplateService;
use Tests\TestCase;

class ZoneTemplateTest extends TestCase
{
    private function domain(): Domain
    {
        return Domain::factory()->forSite(Site::factory()->create())->create();
    }

    private function record(Domain $domain, string $name, string $value): DnsRecord
    {
        return DnsRecord::create([
            'domain_id' => $domain->domain_id,
            'site_id' => $domain->site_id,
            'ttl' => 1800,
            'zone' => $name,
            'type' => 'A',
            'value' => $value,
        ]);
    }

    public function test_zone_page_lists_saved_templates(): void
    {
        $domain = $this->domain();
        DnsZoneTemplate::create([
            'name' => 'web',
            'description' => 'Web records',
            'records' => [['name' => 'www', 'ttl' => 1800, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null]],
            'default_ttl' => 3600,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('domain.show', $domain->domain_id))
            ->assertOk()
            ->assertSee('Zone templates')
            ->assertSee('web')
            ->assertSee('Web records');
    }

    public function test_saves_current_zone_as_a_template(): void
    {
        $domain = $this->domain();
        $this->record($domain, 'www', '192.0.2.10');
        $this->record($domain, 'api', '192.0.2.20');

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.templates.store', $domain->domain_id), [
                'name' => 'web',
                'description' => 'Web records',
            ])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success', 'Saved zone template web.');

        $template = DnsZoneTemplate::where('name', 'web')->firstOrFail();
        $this->assertCount(2, $template->records);
        $this->assertSame('Web records', $template->description);
    }

    public function test_empty_zone_is_rejected(): void
    {
        $domain = $this->domain();

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.templates.store', $domain->domain_id), ['name' => 'empty'])
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHasErrors('name');

        $this->assertSame(0, DnsZoneTemplate::count());
    }

    public function test_applies_a_template_to_another_zone(): void
    {
        $source = $this->domain();
        $this->record($source, 'www', '192.0.2.10');
        $this->record($source, 'api', '192.0.2.20');
        $template = app(ZoneTemplateService::class)->save($source, 'web');
        $target = $this->domain();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->exactly(2))->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.templates.apply', $target->domain_id), [
                'template_id' => $template->id,
            ])
            ->assertRedirect(route('domain.show', $target->domain_id))
            ->assertSessionHas('success', 'Applied 2 DNS records from template web.');

        $records = DnsRecord::where('domain_id', $target->domain_id)->get();
        $this->assertCount(2, $records);
        $this->assertSame(1800, $records->firstWhere('zone', 'www')->ttl);
    }

    public function test_apply_stops_on_a_conflict(): void
    {
        $source = $this->domain();
        $this->record($source, 'www', '192.0.2.10');
        $template = app(ZoneTemplateService::class)->save($source, 'web');
        $target = $this->domain();
        $this->record($target, 'www', '192.0.2.10');

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->expects($this->never())->method('addRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->actingAs(User::factory()->create())
            ->post(route('domain.dns.templates.apply', $target->domain_id), [
                'template_id' => $template->id,
            ])
            ->assertRedirect(route('domain.show', $target->domain_id))
            ->assertSessionHas('error');

        $this->assertSame(1, DnsRecord::where('domain_id', $target->domain_id)->count());
    }

    public function test_deletes_a_template(): void
    {
        $domain = $this->domain();
        $template = DnsZoneTemplate::create([
            'name' => 'web',
            'records' => [['name' => 'www', 'ttl' => 1800, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null]],
            'default_ttl' => 3600,
        ]);

        $this->actingAs(User::factory()->create())
            ->delete(route('domain.dns.templates.delete', [$domain->domain_id, $template->id]))
            ->assertRedirect(route('domain.show', $domain->domain_id))
            ->assertSessionHas('success', 'Deleted zone template web.');

        $this->assertSame(0, DnsZoneTemplate::count());
    }
}
