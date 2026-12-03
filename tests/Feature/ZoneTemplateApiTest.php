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

class ZoneTemplateApiTest extends TestCase
{
    private function tokenHeaders(): array
    {
        $user = User::factory()->create();

        return ['Authorization' => 'Bearer '.$user->createToken('zone-template-test')->plainTextToken];
    }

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

    public function test_lists_saved_templates(): void
    {
        DnsZoneTemplate::create([
            'name' => 'web',
            'description' => 'Web records',
            'records' => [['name' => 'www', 'ttl' => 1800, 'type' => 'A', 'value' => '192.0.2.10', 'priority' => null]],
            'default_ttl' => 3600,
        ]);

        $this->withHeaders($this->tokenHeaders())
            ->getJson('/api/dns/templates')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('templates.0.name', 'web')
            ->assertJsonPath('templates.0.description', 'Web records');
    }

    public function test_saves_a_zone_as_a_template(): void
    {
        $domain = $this->domain();
        $this->record($domain, 'www', '192.0.2.10');
        $this->record($domain, 'api', '192.0.2.20');

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$domain->domain_id}/dns/templates", [
                'name' => 'web',
                'description' => 'Web records',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('template.name', 'web');

        $template = DnsZoneTemplate::where('name', 'web')->firstOrFail();
        $this->assertCount(2, $template->records);
        $this->assertSame('Web records', $template->description);
    }

    public function test_empty_zone_is_rejected(): void
    {
        $domain = $this->domain();

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$domain->domain_id}/dns/templates", ['name' => 'empty'])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame(0, DnsZoneTemplate::count());
    }

    public function test_missing_domain_returns_404(): void
    {
        $this->withHeaders($this->tokenHeaders())
            ->postJson('/api/domains/dom_missing/dns/templates', ['name' => 'web'])
            ->assertNotFound()
            ->assertJsonPath('message', 'Domain not found');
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

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$target->domain_id}/dns/templates/apply", [
                'template_id' => $template->id,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('applied', 2)
            ->assertJsonPath('template', 'web');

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

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$target->domain_id}/dns/templates/apply", [
                'template_id' => $template->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame(1, DnsRecord::where('domain_id', $target->domain_id)->count());
    }

    public function test_apply_rolls_back_on_a_zone_file_failure(): void
    {
        $source = $this->domain();
        $this->record($source, 'www', '192.0.2.10');
        $this->record($source, 'api', '192.0.2.20');
        $template = app(ZoneTemplateService::class)->save($source, 'web');
        $target = $this->domain();

        $dnsService = $this->createMock(DnsService::class);
        $dnsService->method('addRecord')->willReturnCallback(
            function (string $zone, string $name) {
                if ($name !== 'www') {
                    throw new \RuntimeException('Zone file not found.');
                }

                return 'ok';
            }
        );
        $dnsService->expects($this->once())->method('deleteRecord');
        $this->app->instance(DnsService::class, $dnsService);

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$target->domain_id}/dns/templates/apply", [
                'template_id' => $template->id,
            ])
            ->assertStatus(500)
            ->assertJsonPath('success', false);

        $this->assertSame(0, DnsRecord::where('domain_id', $target->domain_id)->count());
    }

    public function test_apply_rejects_a_broken_template(): void
    {
        $target = $this->domain();
        $template = DnsZoneTemplate::create([
            'name' => 'broken',
            'records' => 'not an array',
            'default_ttl' => 3600,
        ]);

        $this->withHeaders($this->tokenHeaders())
            ->postJson("/api/domains/{$target->domain_id}/dns/templates/apply", [
                'template_id' => $template->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);
    }
}
