<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\SiteTable;
use App\Models\Site;
use App\Models\User;
use App\Services\BulkCertificateRenewalService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BulkSslRenewalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_bulk_renew_ssl_renews_selected_sites(): void
    {
        $first = Site::factory()->create();
        $second = Site::factory()->create();

        $service = $this->createMock(BulkCertificateRenewalService::class);
        $service->expects($this->once())
            ->method('renew')
            ->with($this->callback(fn (array $ids): bool => count($ids) === 2), $this->isInstanceOf(User::class))
            ->willReturn(['results' => [], 'renewed' => 2, 'skipped' => 0, 'failed' => 0, 'cancelled' => 0, 'task_id' => 1]);
        $this->app->instance(BulkCertificateRenewalService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$first->site_id, $second->site_id])
            ->call('bulkRenewSsl')
            ->assertSet('selectedSites', [])
            ->assertSee('Renewed certificates for 2 sites.');
    }

    public function test_bulk_renew_ssl_reports_skipped_and_failed_sites(): void
    {
        $site = Site::factory()->create();

        $service = $this->createMock(BulkCertificateRenewalService::class);
        $service->method('renew')
            ->willReturn(['results' => [], 'renewed' => 1, 'skipped' => 1, 'failed' => 1, 'cancelled' => 0, 'task_id' => 1]);
        $this->app->instance(BulkCertificateRenewalService::class, $service);

        Livewire::test(SiteTable::class)
            ->set('selectedSites', [$site->site_id])
            ->call('bulkRenewSsl')
            ->assertSee('Renewed certificates for 1 sites. Skipped 1. Failed 1.');
    }
}
