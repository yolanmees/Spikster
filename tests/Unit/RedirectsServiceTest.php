<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\RedirectsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RedirectsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_saving_rules_calls_daemon_and_stores_them(): void
    {
        $site = Site::factory()->create();
        $rules = [
            ['source' => '/blog*', 'target' => 'https://example.org/articles', 'type' => 302],
            ['source' => '/old', 'target' => '/new', 'type' => 301],
        ];
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRedirects')
            ->with($site->username, $rules)
            ->willReturn(true);

        $service = new RedirectsService($daemon);

        $this->assertTrue($service->save($site, $rules));
        $this->assertSame($rules, $site->fresh()->redirects);
    }

    public function test_empty_list_removes_all_rules(): void
    {
        $site = Site::factory()->create([
            'redirects' => [['source' => '/old', 'target' => '/new', 'type' => 301]],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRedirects')
            ->with($site->username, [])
            ->willReturn(true);

        $service = new RedirectsService($daemon);

        $this->assertTrue($service->save($site, []));
        $this->assertSame([], $site->fresh()->redirects);
    }

    public function test_daemon_failure_keeps_old_rules(): void
    {
        $site = Site::factory()->create([
            'redirects' => [['source' => '/old', 'target' => '/new', 'type' => 301]],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRedirects')->willReturn(false);

        $service = new RedirectsService($daemon);

        $this->assertFalse($service->save($site, [['source' => '/x', 'target' => '/y', 'type' => 302]]));
        $this->assertSame([['source' => '/old', 'target' => '/new', 'type' => 301]], $site->fresh()->redirects);
    }

    public function test_daemon_exception_keeps_old_rules(): void
    {
        $site = Site::factory()->create([
            'redirects' => [['source' => '/old', 'target' => '/new', 'type' => 301]],
        ]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRedirects')
            ->willThrowException(new \RuntimeException('daemon down'));

        $service = new RedirectsService($daemon);

        $this->assertFalse($service->save($site, []));
        $this->assertSame([['source' => '/old', 'target' => '/new', 'type' => 301]], $site->fresh()->redirects);
    }

    public function test_panel_site_cannot_be_changed(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setRedirects');

        $service = new RedirectsService($daemon);

        $this->expectException(\RuntimeException::class);
        $service->save($site, []);
    }

    public function test_normalize_rejects_unsafe_source_and_target(): void
    {
        foreach ([
            ['source' => '/old; return 200', 'target' => '/new', 'type' => 301],
            ['source' => '/old*tail', 'target' => '/new', 'type' => 301],
            ['source' => '/old', 'target' => '/new?a=1', 'type' => 301],
            ['source' => '/old', 'target' => 'javascript:alert(1)', 'type' => 301],
            ['source' => '/old', 'target' => '/new', 'type' => 307],
        ] as $rule) {
            try {
                RedirectsService::normalize([$rule]);
                $this->fail('Expected invalid rule to be rejected: '.json_encode($rule));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_normalize_rejects_duplicate_and_too_many_rules(): void
    {
        $rule = ['source' => '/old', 'target' => '/new', 'type' => 301];

        $this->expectException(\InvalidArgumentException::class);
        RedirectsService::normalize([$rule, $rule]);
    }

    public function test_normalize_rejects_more_than_fifty_rules(): void
    {
        $rules = [];
        for ($i = 0; $i <= RedirectsService::MAX_RULES; $i++) {
            $rules[] = ['source' => '/path'.$i, 'target' => '/new', 'type' => 301];
        }

        $this->expectException(\InvalidArgumentException::class);
        RedirectsService::normalize($rules);
    }

    public function test_rules_ignores_broken_stored_entries(): void
    {
        $site = Site::factory()->create([
            'redirects' => [
                ['source' => '/old', 'target' => '/new', 'type' => 301],
                ['source' => '/bad; rm', 'target' => '/new', 'type' => 301],
                ['source' => '/x', 'target' => '/y', 'type' => 999],
                'not an array',
            ],
        ]);

        $this->assertSame([
            ['source' => '/old', 'target' => '/new', 'type' => 301],
        ], RedirectsService::rules($site));
    }
}
