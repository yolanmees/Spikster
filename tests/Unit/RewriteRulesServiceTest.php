<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\RewriteRulesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RewriteRulesServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_trims_and_keeps_valid_rules(): void
    {
        $this->assertSame([
            ['source' => '/old', 'target' => '/new'],
        ], RewriteRulesService::normalize([[
            'source' => ' /old ',
            'target' => ' /new ',
        ]]));
    }

    public function test_normalize_rejects_unsafe_paths(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RewriteRulesService::normalize([['source' => '/old; deny all;', 'target' => '/new']]);
    }

    public function test_normalize_rejects_daemon_variables(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RewriteRulesService::normalize([['source' => '/old', 'target' => '$uri']]);
    }

    public function test_normalize_rejects_same_source_and_target(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RewriteRulesService::normalize([['source' => '/same', 'target' => '/same']]);
    }

    public function test_normalize_rejects_duplicate_sources(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RewriteRulesService::normalize([
            ['source' => '/old', 'target' => '/a'],
            ['source' => '/OLD', 'target' => '/b'],
        ]);
    }

    public function test_normalize_rejects_too_many_rules(): void
    {
        $rules = [];
        for ($i = 0; $i <= RewriteRulesService::MAX_RULES; $i++) {
            $rules[] = ['source' => '/old'.$i, 'target' => '/new'];
        }

        $this->expectException(\InvalidArgumentException::class);
        RewriteRulesService::normalize($rules);
    }

    public function test_save_calls_daemon_and_stores_state(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRewriteRules')
            ->with($site->username, [['source' => '/old', 'target' => '/new']])
            ->willReturn(true);

        $service = new RewriteRulesService($daemon);

        $this->assertTrue($service->save($site, [['source' => '/old', 'target' => '/new']]));
        $this->assertSame([['source' => '/old', 'target' => '/new']], $site->fresh()->rewrite_rules);
    }

    public function test_clearing_rules_sends_an_empty_list(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => [['source' => '/old', 'target' => '/new']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRewriteRules')
            ->with($site->username, [])
            ->willReturn(true);

        $service = new RewriteRulesService($daemon);

        $this->assertTrue($service->save($site, []));
        $this->assertSame([], $site->fresh()->rewrite_rules);
    }

    public function test_daemon_failure_keeps_old_state(): void
    {
        $old = [['source' => '/old', 'target' => '/new']];
        $site = Site::factory()->create(['rewrite_rules' => $old]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRewriteRules')->willReturn(false);

        $service = new RewriteRulesService($daemon);

        $this->assertFalse($service->save($site, [['source' => '/a', 'target' => '/b']]));
        $this->assertSame($old, $site->fresh()->rewrite_rules);
    }

    public function test_daemon_exception_keeps_old_state(): void
    {
        $old = [['source' => '/old', 'target' => '/new']];
        $site = Site::factory()->create(['rewrite_rules' => $old]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRewriteRules')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new RewriteRulesService($daemon);

        $this->assertFalse($service->save($site, [['source' => '/a', 'target' => '/b']]));
        $this->assertSame($old, $site->fresh()->rewrite_rules);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->create(['panel' => true]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setRewriteRules');

        $service = new RewriteRulesService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->save($site, [['source' => '/old', 'target' => '/new']]);
    }

    public function test_rules_ignores_broken_stored_entries(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => [
            ['source' => '/ok', 'target' => '/yes'],
            ['source' => '$uri', 'target' => '/no'],
            ['source' => '/same', 'target' => '/same!'],
            ['source' => '/ok', 'target' => '/duplicate'],
            'broken',
        ]]);

        $this->assertSame([['source' => '/ok', 'target' => '/yes']], RewriteRulesService::rules($site));
    }
}
