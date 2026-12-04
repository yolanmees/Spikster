<?php

namespace Tests\Unit;

use App\Models\Domain;
use App\Models\Site;
use App\Services\DomainService;
use InvalidArgumentException;
use Tests\TestCase;

class DomainPurposeServiceTest extends TestCase
{
    public function test_purpose_normalizes_empty_and_mixed_case_values(): void
    {
        $service = new DomainService;

        $this->assertSame(DomainService::PURPOSE_WEB, DomainService::normalizePurpose(null));
        $this->assertSame(DomainService::PURPOSE_WEB, DomainService::normalizePurpose('  '));
        $this->assertSame(DomainService::PURPOSE_EMAIL, DomainService::normalizePurpose(' EMAIL '));
        $this->assertSame(DomainService::PURPOSE_DNS, DomainService::normalizePurpose('Dns'));
    }

    public function test_purpose_rejects_unknown_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DomainService::normalizePurpose('mail');
    }

    public function test_email_and_dns_only_domains_are_created_without_a_site_link(): void
    {
        $site = Site::factory()->create();
        $service = new DomainService;

        $email = $service->createDomain([
            'domain' => 'mail.test',
            'server_id' => $site->server_id,
            'site_id' => $site->site_id,
            'purpose' => 'email',
        ]);
        $dns = $service->createDomain([
            'domain' => 'dns.test',
            'server_id' => $site->server_id,
            'site_id' => $site->site_id,
            'purpose' => 'dns',
        ]);

        $this->assertSame(DomainService::PURPOSE_EMAIL, $email->purpose);
        $this->assertSame(DomainService::PURPOSE_DNS, $dns->purpose);
        $this->assertNull($email->site_id);
        $this->assertNull($dns->site_id);
    }

    public function test_web_domains_keep_their_site_link(): void
    {
        $site = Site::factory()->create();

        $domain = (new DomainService)->createDomain([
            'domain' => 'web.test',
            'server_id' => $site->server_id,
            'site_id' => $site->site_id,
            'purpose' => 'web',
        ]);

        $this->assertSame($site->site_id, $domain->site_id);
    }

    public function test_set_purpose_detaches_the_site_for_email_and_dns(): void
    {
        $site = Site::factory()->create();
        $domain = Domain::factory()->forSite($site)->create(['domain' => 'before.test']);
        $service = new DomainService;

        $email = $service->setPurpose($domain, DomainService::PURPOSE_EMAIL);

        $this->assertSame(DomainService::PURPOSE_EMAIL, $email->purpose);
        $this->assertNull($email->site_id);

        $web = $service->setPurpose($email, DomainService::PURPOSE_WEB);

        $this->assertSame(DomainService::PURPOSE_WEB, $web->purpose);
        $this->assertNull($web->site_id);
    }

    public function test_update_domain_keeps_purpose_when_it_is_not_sent(): void
    {
        $site = Site::factory()->create();
        $domain = Domain::factory()->create([
            'domain' => 'keep.test',
            'server_id' => $site->server_id,
            'purpose' => DomainService::PURPOSE_DNS,
        ]);

        $updated = (new DomainService)->updateDomain($domain, ['domain' => 'renamed.test']);

        $this->assertSame('renamed.test', $updated->domain);
        $this->assertSame(DomainService::PURPOSE_DNS, $updated->purpose);
    }
}
