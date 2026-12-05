<?php

namespace Tests\Unit;

use App\Jobs\PublishReleaseOnPush;
use App\Models\Site;
use App\Services\ZeroDowntimeReleaseService;
use Tests\TestCase;

class PublishReleaseOnPushTest extends TestCase
{
    public function test_job_activates_a_release_with_the_webhook_trigger(): void
    {
        $site = Site::factory()->withRepository()->create();
        $commit = str_repeat('b', 40);
        $captured = [];

        $service = $this->createMock(ZeroDowntimeReleaseService::class);
        $service->expects($this->once())->method('activate')->willReturnCallback(
            function ($argSite, $branch, $userId, $triggeredBy, $commitHash) use (&$captured): array {
                $captured = [$argSite, $branch, $userId, $triggeredBy, $commitHash];

                return ['success' => true, 'release_dir' => null, 'deployment' => null, 'message' => 'ok'];
            }
        );

        (new PublishReleaseOnPush($site->site_id, 'main', $commit))->handle($service);

        $this->assertInstanceOf(Site::class, $captured[0]);
        $this->assertSame($site->site_id, $captured[0]->site_id);
        $this->assertSame(['main', null, 'webhook', $commit], array_slice($captured, 1));
    }

    public function test_job_ignores_a_missing_site(): void
    {
        $service = $this->createMock(ZeroDowntimeReleaseService::class);
        $service->expects($this->never())->method('activate');

        (new PublishReleaseOnPush('ste_missing', 'main', str_repeat('c', 40)))->handle($service);

        $this->assertTrue(true);
    }
}
