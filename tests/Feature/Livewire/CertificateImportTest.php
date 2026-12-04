<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\CertificateImport;
use App\Models\Site;
use App\Services\CertificateImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CertificateImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_imports_a_certificate_and_clears_the_form(): void
    {
        $site = Site::factory()->create();

        $service = $this->createMock(CertificateImportService::class);
        $service->expects($this->once())
            ->method('import')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()), 'CERT', 'CHAIN', 'KEY')
            ->willReturn(true);
        $this->app->instance(CertificateImportService::class, $service);

        Livewire::test(CertificateImport::class, ['site' => $site])
            ->set('certificate', 'CERT')
            ->set('chain', 'CHAIN')
            ->set('privateKey', 'KEY')
            ->call('import')
            ->assertSet('certificate', '')
            ->assertSet('chain', '')
            ->assertSet('privateKey', '')
            ->assertSee('Certificate imported');
    }

    public function test_component_shows_error_when_import_fails(): void
    {
        $site = Site::factory()->create();

        $service = $this->createMock(CertificateImportService::class);
        $service->method('import')->willReturn(false);
        $this->app->instance(CertificateImportService::class, $service);

        Livewire::test(CertificateImport::class, ['site' => $site])
            ->set('certificate', 'CERT')
            ->set('chain', 'CHAIN')
            ->set('privateKey', 'KEY')
            ->call('import')
            ->assertSee('Could not import the certificate');
    }

    public function test_component_requires_all_pem_fields(): void
    {
        $site = Site::factory()->create();

        Livewire::test(CertificateImport::class, ['site' => $site])
            ->call('import')
            ->assertHasErrors(['certificate', 'chain', 'privateKey']);
    }
}
