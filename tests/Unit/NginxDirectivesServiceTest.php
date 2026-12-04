<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\NginxDirectivesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NginxDirectivesServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_trims_directives_and_values(): void
    {
        $this->assertSame(
            [['directive' => 'client_max_body_size', 'value' => '10M']],
            NginxDirectivesService::normalize([['directive' => ' client_max_body_size ', 'value' => ' 10M ']])
        );
        $this->assertSame([], NginxDirectivesService::normalize([]));
    }

    public function test_normalize_rejects_unknown_directives(): void
    {
        foreach (['', 'location /', 'add_header', '$var', 'client_max_body_size; deny all'] as $directive) {
            try {
                NginxDirectivesService::normalize([['directive' => $directive, 'value' => 'on']]);
                $this->fail("Directive {$directive} should be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('not allowed', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_unsafe_values(): void
    {
        $this->assertSame(
            [['directive' => 'client_max_body_size', 'value' => '10M']],
            NginxDirectivesService::normalize([['directive' => 'client_max_body_size', 'value' => '10M']])
        );

        foreach (['', '10M; deny all', "10\nM", '$proxy_add_x_forwarded_for'] as $value) {
            try {
                NginxDirectivesService::normalize([['directive' => 'client_max_body_size', 'value' => $value]]);
                $this->fail("Value {$value} should be rejected");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('not allowed', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_wrong_value_types(): void
    {
        foreach (['autoindex' => 'yes', 'client_max_body_size' => 'on', 'server_tokens' => '10M'] as $directive => $value) {
            try {
                NginxDirectivesService::normalize([['directive' => $directive, 'value' => $value]]);
                $this->fail("Value {$value} should be rejected for {$directive}");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('not allowed', $e->getMessage());
            }
        }
    }

    public function test_normalize_rejects_duplicate_directives(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        NginxDirectivesService::normalize([
            ['directive' => 'autoindex', 'value' => 'on'],
            ['directive' => 'autoindex', 'value' => 'off'],
        ]);
    }

    public function test_normalize_rejects_too_many_directives(): void
    {
        $rules = [];
        foreach (NginxDirectivesService::directives() as $directive) {
            $rules[] = ['directive' => $directive, 'value' => $directive === 'autoindex' ? 'on' : '10'];
        }
        $rules[] = ['directive' => 'client_max_body_size', 'value' => '1M'];

        $this->expectException(\InvalidArgumentException::class);
        NginxDirectivesService::normalize($rules);
    }

    public function test_save_sends_directives_to_daemon_and_stores_them(): void
    {
        $site = Site::factory()->create(['nginx_directives' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setNginxDirectives')
            ->with($site->username, [['directive' => 'client_max_body_size', 'value' => '10M']])
            ->willReturn(true);
        $service = new NginxDirectivesService($daemon);

        $this->assertTrue($service->save($site, [['directive' => 'client_max_body_size', 'value' => '10M']]));
        $this->assertSame([['directive' => 'client_max_body_size', 'value' => '10M']], $site->fresh()->nginx_directives);
    }

    public function test_save_does_not_store_when_daemon_rejects_change(): void
    {
        $site = Site::factory()->create(['nginx_directives' => [['directive' => 'autoindex', 'value' => 'on']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('setNginxDirectives')->willReturn(false);
        $service = new NginxDirectivesService($daemon);

        $this->assertFalse($service->save($site, []));
        $this->assertSame([['directive' => 'autoindex', 'value' => 'on']], $site->fresh()->nginx_directives);
    }

    public function test_save_does_not_store_when_daemon_throws(): void
    {
        $site = Site::factory()->create(['nginx_directives' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())->method('setNginxDirectives')->willThrowException(new \RuntimeException('offline'));
        $service = new NginxDirectivesService($daemon);

        $this->assertFalse($service->save($site, [['directive' => 'autoindex', 'value' => 'on']]));
        $this->assertNull($site->fresh()->nginx_directives);
    }

    public function test_save_refuses_panel_site(): void
    {
        $site = Site::factory()->panel()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setNginxDirectives');

        $this->expectException(\RuntimeException::class);
        (new NginxDirectivesService($daemon))->save($site, []);
    }

    public function test_rules_ignores_broken_stored_entries(): void
    {
        $site = Site::factory()->create(['nginx_directives' => [
            ['directive' => 'client_max_body_size', 'value' => '10M'],
            ['directive' => 'add_header', 'value' => 'X-Test on'],
            ['directive' => 'autoindex', 'value' => 'on'],
            ['directive' => 'autoindex', 'value' => 'off'],
            ['directive' => 'client_max_body_size', 'value' => 'bad'],
            'broken',
        ]]);

        $this->assertSame([
            ['directive' => 'client_max_body_size', 'value' => '10M'],
            ['directive' => 'autoindex', 'value' => 'on'],
        ], NginxDirectivesService::rules($site));
    }
}
