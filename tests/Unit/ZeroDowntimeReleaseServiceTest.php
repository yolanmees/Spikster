<?php

namespace Tests\Unit;

use App\Models\Deployment;
use App\Models\Site;
use App\Services\RemoteDaemonService;
use App\Services\ZeroDowntimeReleaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ZeroDowntimeReleaseServiceTest extends TestCase
{
    use RefreshDatabase;

    private function site(): Site
    {
        return Site::factory()->withRepository()->withPhp('8.4')->create([
            'build_command' => 'npm run build',
            'publish_dir' => 'dist',
        ]);
    }

    public function test_activate_swaps_the_link_and_points_nginx_at_the_release(): void
    {
        $site = $this->site();
        $releaseDir = '/home/'.$site->username.'/releases/release-20261205-120000.000000000';

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->exactly(2))->method('send')->willReturnCallback(
            fn ($server, string $action, array $params): array => $action === 'site.release-activate'
                ? ['success' => true, 'output' => $releaseDir]
                : $this->assertRootCall($site, $params)
        );

        $result = (new ZeroDowntimeReleaseService($daemon))->activate($site);

        $this->assertTrue($result['success']);
        $this->assertSame($releaseDir, $result['release_dir']);
        $this->assertSame('success', $result['deployment']->status);
        $this->assertSame('success', Deployment::where('site_id', $site->site_id)->firstOrFail()->status);
    }

    public function test_failed_activation_keeps_the_deployment_failed_and_skips_the_root_call(): void
    {
        $site = $this->site();

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => false,
            'error' => 'build failed',
        ]);

        $result = (new ZeroDowntimeReleaseService($daemon))->activate($site);

        $this->assertFalse($result['success']);
        $this->assertNull($result['release_dir']);
        $this->assertSame('failed', $result['deployment']->status);
        $this->assertSame('build failed', $result['deployment']->error_message);
    }

    public function test_invalid_release_path_is_rejected(): void
    {
        $site = $this->site();

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('send')->willReturn([
            'success' => true,
            'output' => '/etc/passwd',
        ]);

        $result = (new ZeroDowntimeReleaseService($daemon))->activate($site);

        $this->assertFalse($result['success']);
        $this->assertSame('failed', $result['deployment']->status);
    }

    public function test_invalid_branch_is_rejected_before_any_daemon_call(): void
    {
        $site = $this->site();

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->never())->method('send');

        try {
            (new ZeroDowntimeReleaseService($daemon))->activate($site, 'main; rm -rf /');
            $this->fail('Expected an invalid branch to be rejected');
        } catch (\InvalidArgumentException) {
            $this->assertSame(0, Deployment::where('site_id', $site->site_id)->count());
        }
    }

    private function assertRootCall(Site $site, array $params): array
    {
        $this->assertSame('dist', $params['publish_dir']);
        $this->assertSame($site->username, $params['username']);

        return ['success' => true, 'output' => 'release root updated'];
    }
}
