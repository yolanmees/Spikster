<?php

namespace Tests\Unit;

use App\Models\Deployment;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use App\Services\ZeroDowntimeReleaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ZeroDowntimeReleaseServiceRollbackTest extends TestCase
{
    use RefreshDatabase;

    private function site(): Site
    {
        return Site::factory()->withRepository()->create();
    }

    public function test_rollback_points_at_the_previous_release(): void
    {
        $site = $this->site();
        $releaseDir = '/home/'.$site->username.'/releases/release-20261205-110000.000000000';

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturnCallback(
            fn ($server, string $action, array $params): array => $this->assertRollbackCall($site, $action, $params, '', $releaseDir)
        );

        $result = (new ZeroDowntimeReleaseService($daemon))->rollback($site);

        $this->assertTrue($result['success']);
        $this->assertSame($releaseDir, $result['release_dir']);
        $this->assertSame('rollback', $result['deployment']->branch);
        $this->assertSame('success', $result['deployment']->status);
        $this->assertSame(['swap symlink'], $result['deployment']->steps);
    }

    public function test_rollback_accepts_a_checked_release_dir(): void
    {
        $site = $this->site();
        $releaseDir = '/home/'.$site->username.'/releases/release-20261205-100000.000000000';

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturnCallback(
            fn ($server, string $action, array $params): array => $this->assertRollbackCall($site, $action, $params, $releaseDir, $releaseDir)
        );

        $result = (new ZeroDowntimeReleaseService($daemon))->rollback($site, $releaseDir);

        $this->assertTrue($result['success']);
        $this->assertSame($releaseDir, $result['release_dir']);
    }

    public function test_rollback_rejects_a_release_dir_outside_the_site(): void
    {
        $site = $this->site();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');

        try {
            (new ZeroDowntimeReleaseService($daemon))->rollback($site, '/etc/passwd');
            $this->fail('Expected an invalid release dir to be rejected');
        } catch (\InvalidArgumentException) {
            $this->assertSame(0, Deployment::where('site_id', $site->site_id)->count());
        }
    }

    public function test_failed_daemon_call_marks_the_deployment_failed(): void
    {
        $site = $this->site();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => false,
            'error' => 'no previous release',
        ]);

        $result = (new ZeroDowntimeReleaseService($daemon))->rollback($site);

        $this->assertFalse($result['success']);
        $this->assertNull($result['release_dir']);
        $this->assertSame('failed', $result['deployment']->status);
        $this->assertSame('no previous release', $result['deployment']->error_message);
    }

    public function test_invalid_daemon_path_is_rejected(): void
    {
        $site = $this->site();
        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => true,
            'output' => '/etc/passwd',
        ]);

        $result = (new ZeroDowntimeReleaseService($daemon))->rollback($site);

        $this->assertFalse($result['success']);
        $this->assertSame('failed', $result['deployment']->status);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function assertRollbackCall(Site $site, string $action, array $params, string $wantedDir, string $releaseDir): array
    {
        $this->assertSame('site.release-rollback', $action);
        $this->assertSame($site->username, $params['username']);
        $this->assertSame($wantedDir, $params['release_dir']);

        return ['success' => true, 'output' => $releaseDir];
    }
}
