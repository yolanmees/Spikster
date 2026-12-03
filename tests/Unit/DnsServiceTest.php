<?php

namespace Tests\Unit;

use App\Services\DnsService;
use Tests\TestCase;

class DnsServiceTest extends TestCase
{
    private DnsService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DnsService;
    }

    public function test_allowed_record_types_are_validated(): void
    {
        $this->assertContains('A', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('AAAA', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('CNAME', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('MX', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('TXT', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('SRV', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('CAA', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('TLSA', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('HTTPS', DnsService::ALLOWED_RECORD_TYPES);
        $this->assertContains('SVCB', DnsService::ALLOWED_RECORD_TYPES);
    }

    public function test_service_binding_records_need_priority_and_target(): void
    {
        $this->assertStringContainsString('priority and a target', $this->recordError('HTTPS', '1'));
        $this->assertStringContainsString('priority and a target', $this->recordError('SVCB', '2'));
    }

    public function test_service_binding_records_reject_bad_priority(): void
    {
        $this->assertStringContainsString('priority must be a number', $this->recordError('HTTPS', 'abc app.example.com.'));
        $this->assertStringContainsString('priority must be a number', $this->recordError('SVCB', '65536 app.example.com.'));
    }

    public function test_service_binding_records_reject_bad_target(): void
    {
        $this->assertStringContainsString('target must be a domain name', $this->recordError('HTTPS', '1 bad_target.example.com.'));
        $this->assertStringContainsString('target must be a domain name', $this->recordError('SVCB', '1 -bad-.example.com.'));
    }

    public function test_valid_service_binding_values_pass_validation(): void
    {
        $this->assertSame('Zone file not found.', $this->recordError('HTTPS', '1 . alpn="h2,h3"'));
        $this->assertSame('Zone file not found.', $this->recordError('SVCB', '0 app.example.com. port=8443'));
    }

    public function test_caa_records_need_flags_tag_and_value(): void
    {
        $this->assertStringContainsString('flags, a tag and a value', $this->recordError('CAA', '0 issue'));
    }

    public function test_caa_records_reject_bad_flags_and_tag(): void
    {
        $this->assertStringContainsString('flags must be a number', $this->recordError('CAA', 'abc issue letsencrypt.org'));
        $this->assertStringContainsString('flags must be a number', $this->recordError('CAA', '256 issue letsencrypt.org'));
        $this->assertStringContainsString('tag must be', $this->recordError('CAA', '0 unknown letsencrypt.org'));
    }

    public function test_caa_records_reject_quoted_or_spaced_values(): void
    {
        $this->assertStringContainsString('without quotes or spaces', $this->recordError('CAA', '0 issue "letsencrypt.org"'));
    }

    public function test_valid_caa_values_pass_validation(): void
    {
        $this->assertSame('Zone file not found.', $this->recordError('CAA', '0 issue letsencrypt.org'));
        $this->assertSame('Zone file not found.', $this->recordError('CAA', '128 iodef mailto:admin@example.com'));
    }

    public function test_tlsa_records_need_four_fields(): void
    {
        $this->assertStringContainsString('usage, selector, matching type', $this->recordError('TLSA', '3 1 1'));
    }

    public function test_tlsa_records_reject_bad_numbers(): void
    {
        $hex = str_repeat('ab', 32);
        $this->assertStringContainsString('usage must be', $this->recordError('TLSA', '4 1 1 '.$hex));
        $this->assertStringContainsString('selector must be', $this->recordError('TLSA', '3 2 1 '.$hex));
        $this->assertStringContainsString('matching type must be', $this->recordError('TLSA', '3 1 3 '.$hex));
    }

    public function test_tlsa_records_reject_bad_certificate_data(): void
    {
        $this->assertStringContainsString('hex string of even length', $this->recordError('TLSA', '3 1 1 xyzxyz'));
        $this->assertStringContainsString('hex string of even length', $this->recordError('TLSA', '3 1 1 abc'));
        $this->assertStringContainsString('64 hex characters', $this->recordError('TLSA', '3 1 1 '.str_repeat('ab', 8)));
        $this->assertStringContainsString('128 hex characters', $this->recordError('TLSA', '3 1 2 '.str_repeat('ab', 32)));
    }

    public function test_valid_tlsa_values_pass_validation(): void
    {
        $this->assertSame('Zone file not found.', $this->recordError('TLSA', '3 1 1 '.str_repeat('ab', 32)));
        $this->assertSame('Zone file not found.', $this->recordError('TLSA', '3 1 2 '.str_repeat('cd', 64)));
    }

    private function recordError(string $type, string $value): string
    {
        try {
            $this->service->addRecord('example.com', '@', $type, $value);
        } catch (\Exception $e) {
            return $e->getMessage();
        }

        return '';
    }

    public function test_add_zone_requires_zone_email_and_nameservers(): void
    {
        $this->expectException(\Exception::class);
        $this->service->addZone('', '', []);
    }

    public function test_invalid_zone_name_rejected(): void
    {
        $this->expectException(\Exception::class);
        $this->service->addZone('-invalid-zone-', 'admin@example.com', ['ns1.example.com', 'ns2.example.com']);
    }

    public function test_add_record_requires_all_params(): void
    {
        $this->expectException(\Exception::class);
        $this->service->addRecord('', '', '', '');
    }

    public function test_unsupported_record_type_rejected(): void
    {
        $this->expectException(\Exception::class);
        $this->service->addRecord('example.com', '@', 'INVALID_TYPE', '127.0.0.1');
    }

    public function test_delete_zone_requires_zone_param(): void
    {
        $this->expectException(\Exception::class);
        $this->service->deleteZone('');
    }

    public function test_delete_record_requires_all_params(): void
    {
        $this->expectException(\Exception::class);
        $this->service->deleteRecord('', '', '', '');
    }

    public function test_enable_dnssec_rejects_invalid_zone(): void
    {
        $this->expectException(\Exception::class);
        $this->service->enableDnssec('-invalid-zone-');
    }

    public function test_unsupported_record_type_rejected_on_delete(): void
    {
        $this->expectException(\Exception::class);
        $this->service->deleteRecord('example.com', '@', 'INVALID', '127.0.0.1');
    }

    public function test_add_zone_with_fewer_than_2_nameservers_rejected(): void
    {
        $result = $this->service->addZone('example.com', 'admin@example.com', ['ns1.example.com']);
        $decoded = json_decode($result, true);
        $this->assertSame(1, $decoded['code']);
        $this->assertStringContainsString('At least 2', $decoded['message']);
    }

    public function test_add_zone_with_more_than_13_nameservers_rejected(): void
    {
        $ns = [];
        for ($i = 0; $i < 14; $i++) {
            $ns[] = "ns{$i}.example.com";
        }
        $result = $this->service->addZone('example.com', 'admin@example.com', $ns);
        $decoded = json_decode($result, true);
        $this->assertSame(1, $decoded['code']);
        $this->assertStringContainsString('at most 13', $decoded['message']);
    }

    public function test_invalid_email_rejected(): void
    {
        $result = $this->service->addZone('example.com', 'not-an-email', ['ns1.example.com', 'ns2.example.com']);
        $decoded = json_decode($result, true);
        $this->assertSame(1, $decoded['code']);
    }
}
