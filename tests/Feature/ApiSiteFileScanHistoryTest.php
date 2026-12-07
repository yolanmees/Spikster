<?php

namespace Tests\Feature;

use App\Models\ScanResult;
use App\Models\Site;
use App\Models\User;
use App\Services\MalwareScannerService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class ApiSiteFileScanHistoryTest extends TestCase
{
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_file_scan_result_is_saved_and_returned(): void
    {
        $site = Site::factory()->create();
        $scanner = $this->createMock(MalwareScannerService::class);
        $scanner->expects($this->once())
            ->method('scanSite')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()))
            ->willReturn([
                'scanned' => true,
                'files_scanned' => 12,
                'findings_count' => 1,
                'findings' => [['file' => '/shell.php', 'pattern' => 'eval', 'line' => 3]],
                'is_clean' => false,
            ]);
        $this->app->instance(MalwareScannerService::class, $scanner);

        $this->postJson("/api/sites/{$site->site_id}/file-scan", [], $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('scan.findings_count', 1);

        $saved = ScanResult::where('site_id', $site->site_id)->firstOrFail();
        $this->assertSame('site-scan', $saved->type);
        $this->assertSame('warning', $saved->status);
        $this->assertSame(12, $saved->files_scanned);
        $this->assertSame(1, $saved->findings_count);
    }

    public function test_history_returns_newest_scans_for_one_site_only(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();

        ScanResult::create([
            'site_id' => $site->site_id,
            'type' => 'site-scan',
            'status' => 'clean',
            'findings_count' => 0,
            'files_scanned' => 10,
            'scanned_at' => now()->subDay(),
        ]);
        ScanResult::create([
            'site_id' => $site->site_id,
            'type' => 'site-scan',
            'status' => 'warning',
            'findings_count' => 2,
            'files_scanned' => 20,
            'scanned_at' => now(),
        ]);
        ScanResult::create([
            'site_id' => $other->site_id,
            'type' => 'site-scan',
            'status' => 'clean',
            'scanned_at' => now(),
        ]);
        ScanResult::create([
            'site_id' => $site->site_id,
            'type' => 'malware',
            'status' => 'warning',
            'scanned_at' => now(),
        ]);

        $this->getJson("/api/sites/{$site->site_id}/file-scans", $this->headers)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'scans')
            ->assertJsonPath('scans.0.status', 'warning')
            ->assertJsonPath('scans.1.status', 'clean');
    }

    public function test_history_honours_limit_and_rejects_bad_limit(): void
    {
        $site = Site::factory()->create();
        foreach (range(1, 3) as $i) {
            ScanResult::create([
                'site_id' => $site->site_id,
                'type' => 'site-scan',
                'status' => 'clean',
                'scanned_at' => now()->subMinutes($i),
            ]);
        }

        $this->getJson("/api/sites/{$site->site_id}/file-scans?limit=2", $this->headers)
            ->assertOk()
            ->assertJsonCount(2, 'scans');

        $this->getJson("/api/sites/{$site->site_id}/file-scans?limit=99", $this->headers)
            ->assertStatus(422);
    }
}
