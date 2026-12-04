<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\PhpSettings;
use App\Models\Site;
use App\Services\DaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PhpSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_stores_the_php_settings(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => null]);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('updateSitePHPSettings')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()), $this->anything())
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpSettings::class, ['siteId' => $site->site_id])
            ->set('values.php_memory_limit', ' 512m ')
            ->call('save')
            ->assertSee('PHP settings saved.');

        $this->assertSame('512M', $site->fresh()->php_memory_limit);
    }

    public function test_invalid_value_is_not_sent_to_daemon(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('updateSitePHPSettings');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpSettings::class, ['siteId' => $site->site_id])
            ->set('values.php_memory_limit', '512M; deny all;')
            ->call('save')
            ->assertSee('Use a whole number');

        $this->assertSame('256M', $site->fresh()->php_memory_limit);
    }

    public function test_daemon_failure_keeps_old_settings(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('updateSitePHPSettings')->willReturn(false);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpSettings::class, ['siteId' => $site->site_id])
            ->set('values.php_memory_limit', '512M')
            ->call('save')
            ->assertSee('Could not update PHP settings.');

        $this->assertSame('256M', $site->fresh()->php_memory_limit);
    }

    public function test_empty_value_clears_the_override(): void
    {
        $site = Site::factory()->create(['php_memory_limit' => '256M']);
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('updateSitePHPSettings')
            ->with($this->anything(), $this->callback(fn (array $values) => $values['php_memory_limit'] === ''))
            ->willReturn(true);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(PhpSettings::class, ['siteId' => $site->site_id])
            ->set('values.php_memory_limit', '')
            ->call('save')
            ->assertSee('PHP settings saved.');

        $this->assertNull($site->fresh()->php_memory_limit);
    }
}
