<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\FileIntegrity;
use App\Models\Site;
use App\Services\FileIntegrityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FileIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_saves_baseline_and_shows_file_count(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(FileIntegrityService::class);
        $service->expects($this->once())
            ->method('generateBaseline')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()))
            ->willReturn(['generated' => true, 'files_count' => 42]);
        $service->expects($this->never())->method('verify');
        $this->app->instance(FileIntegrityService::class, $service);

        Livewire::test(FileIntegrity::class, ['site' => $site])
            ->call('generate')
            ->assertSet('filesCount', 42)
            ->assertSet('ok', true)
            ->assertSee('Baseline saved for 42 files.');
    }

    public function test_generate_reports_failure(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(FileIntegrityService::class);
        $service->method('generateBaseline')->willReturn(['generated' => false, 'error' => 'Site root not found']);
        $this->app->instance(FileIntegrityService::class, $service);

        Livewire::test(FileIntegrity::class, ['site' => $site])
            ->call('generate')
            ->assertSet('ok', false)
            ->assertSee('Site root not found');
    }

    public function test_verify_lists_changed_files(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(FileIntegrityService::class);
        $service->expects($this->once())
            ->method('verify')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()))
            ->willReturn([
                'verified' => false,
                'domain' => $site->domain,
                'total_changes' => 2,
                'changes' => [
                    ['type' => 'modified', 'file' => '/index.php'],
                    ['type' => 'new', 'file' => '/uploads/shell.php'],
                ],
            ]);
        $this->app->instance(FileIntegrityService::class, $service);

        Livewire::test(FileIntegrity::class, ['site' => $site])
            ->call('verify')
            ->assertSet('ok', false)
            ->assertSet('changeCount', 2)
            ->assertSee('2 file changes found.')
            ->assertSee('modified')
            ->assertSee('/index.php')
            ->assertSee('/uploads/shell.php');
    }

    public function test_verify_reports_clean_site(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(FileIntegrityService::class);
        $service->method('verify')->willReturn([
            'verified' => true,
            'domain' => $site->domain,
            'total_changes' => 0,
            'changes' => [],
        ]);
        $this->app->instance(FileIntegrityService::class, $service);

        Livewire::test(FileIntegrity::class, ['site' => $site])
            ->call('verify')
            ->assertSet('ok', true)
            ->assertSet('changeCount', 0)
            ->assertSee('No file changes found.');
    }

    public function test_verify_reports_missing_baseline(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(FileIntegrityService::class);
        $service->method('verify')->willReturn(['verified' => false, 'error' => 'No baseline found. Run generate first.']);
        $this->app->instance(FileIntegrityService::class, $service);

        Livewire::test(FileIntegrity::class, ['site' => $site])
            ->call('verify')
            ->assertSet('ok', false)
            ->assertSee('No baseline found. Run generate first.');
    }
}
