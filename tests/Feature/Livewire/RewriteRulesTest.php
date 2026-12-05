<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\RewriteRules;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RewriteRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_and_save_stores_the_rules(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRewriteRules')
            ->with($site->username, [['source' => '/old', 'target' => '/new']])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RewriteRules::class, ['site' => $site])
            ->set('source', '/old')
            ->set('target', '/new')
            ->call('addRule')
            ->assertSet('rules', [['source' => '/old', 'target' => '/new']])
            ->call('save')
            ->assertSet('site.rewrite_rules', [['source' => '/old', 'target' => '/new']])
            ->assertSee('Rewrite rules saved.');
    }

    public function test_invalid_rule_is_not_added_or_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('setRewriteRules');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RewriteRules::class, ['site' => $site])
            ->set('source', '/old; deny all;')
            ->set('target', '/new')
            ->call('addRule')
            ->assertSet('rules', [])
            ->assertSee('Invalid source path');
    }

    public function test_remove_rule_clears_it_before_save(): void
    {
        $site = Site::factory()->create(['rewrite_rules' => [['source' => '/old', 'target' => '/new']]]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('setRewriteRules')
            ->with($site->username, [])
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RewriteRules::class, ['site' => $site])
            ->call('removeRule', 0)
            ->assertSet('rules', [])
            ->call('save')
            ->assertSet('site.rewrite_rules', [])
            ->assertSee('Rewrite rules saved.');
    }

    public function test_daemon_failure_keeps_old_rules(): void
    {
        $old = [['source' => '/old', 'target' => '/new']];
        $site = Site::factory()->create(['rewrite_rules' => $old]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('setRewriteRules')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(RewriteRules::class, ['site' => $site])
            ->call('removeRule', 0)
            ->call('save')
            ->assertSet('site.rewrite_rules', $old)
            ->assertSee('Could not save rewrite rules.');
    }
}
