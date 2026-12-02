<?php

namespace Tests\Unit;

use App\Services\DnsConflictService;
use Tests\TestCase;

class DnsConflictServiceTest extends TestCase
{
    private DnsConflictService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DnsConflictService;
    }

    public function test_duplicate_record_is_rejected(): void
    {
        $existing = [['id' => 1, 'zone' => 'www', 'type' => 'A', 'value' => '192.0.2.10']];

        $conflict = $this->service->findConflict($existing, 'WWW.example.com.', 'a', '192.0.2.10', 'example.com');

        $this->assertNotNull($conflict);
        $this->assertStringContainsString('duplicate A record', $conflict);
    }

    public function test_different_values_at_same_name_are_allowed(): void
    {
        $existing = [['id' => 1, 'zone' => 'www', 'type' => 'A', 'value' => '192.0.2.10']];

        $this->assertNull($this->service->findConflict($existing, 'www', 'A', '192.0.2.11', 'example.com'));
    }

    public function test_other_types_at_same_name_are_allowed(): void
    {
        $existing = [['id' => 1, 'zone' => '@', 'type' => 'A', 'value' => '192.0.2.10']];

        $this->assertNull($this->service->findConflict($existing, '@', 'AAAA', '2001:db8::1', 'example.com'));
    }

    public function test_cname_cannot_be_added_where_another_record_exists(): void
    {
        $existing = [['id' => 1, 'zone' => 'www', 'type' => 'A', 'value' => '192.0.2.10']];

        $conflict = $this->service->findConflict($existing, 'www', 'CNAME', 'app.example.com.', 'example.com');

        $this->assertNotNull($conflict);
        $this->assertStringContainsString('CNAME', $conflict);
    }

    public function test_no_record_can_be_added_where_a_cname_exists(): void
    {
        $existing = [['id' => 1, 'zone' => 'www', 'type' => 'CNAME', 'value' => 'app.example.com.']];

        $conflict = $this->service->findConflict($existing, 'www', 'TXT', 'hello', 'example.com');

        $this->assertNotNull($conflict);
        $this->assertStringContainsString('CNAME', $conflict);
    }

    public function test_two_cnames_at_same_name_conflict(): void
    {
        $existing = [['id' => 1, 'zone' => 'www', 'type' => 'CNAME', 'value' => 'old.example.com.']];

        $this->assertNotNull($this->service->findConflict($existing, 'www', 'CNAME', 'new.example.com.', 'example.com'));
    }

    public function test_cname_at_zone_apex_is_rejected(): void
    {
        $conflict = $this->service->findConflict([], '@', 'CNAME', 'app.example.com.', 'example.com');

        $this->assertNotNull($conflict);
        $this->assertStringContainsString('zone apex', $conflict);
    }

    public function test_cname_cannot_point_to_itself(): void
    {
        $conflict = $this->service->findConflict([], 'www', 'CNAME', 'www.example.com.', 'example.com');

        $this->assertNotNull($conflict);
        $this->assertStringContainsString('itself', $conflict);
    }

    public function test_excluded_record_does_not_block_an_update(): void
    {
        $existing = [['id' => 7, 'zone' => 'www', 'type' => 'A', 'value' => '192.0.2.10']];

        $this->assertNull($this->service->findConflict($existing, 'www', 'A', '192.0.2.11', 'example.com', 7));
    }

    public function test_records_at_other_names_do_not_conflict(): void
    {
        $existing = [
            ['id' => 1, 'zone' => 'api', 'type' => 'A', 'value' => '192.0.2.10'],
            ['id' => 2, 'zone' => 'mail', 'type' => 'CNAME', 'value' => 'app.example.com.'],
        ];

        $this->assertNull($this->service->findConflict($existing, 'www', 'A', '192.0.2.10', 'example.com'));
        $this->assertNull($this->service->findConflict($existing, 'www', 'CNAME', 'app.example.com.', 'example.com'));
    }
}
