<?php

namespace Tests\Unit;

use App\Events\SiteCreatedByJob;
use App\Jobs\CreateSiteJob;
use App\Models\Site;
use App\Models\User;
use App\Services\LongTaskService;
use App\Services\SiteService;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CreateSiteTaskTest extends TestCase
{
    public function test_job_marks_its_task_done(): void
    {
        Event::fake([SiteCreatedByJob::class]);

        $user = User::factory()->create();
        $service = app(LongTaskService::class);
        $task = $service->start('site.create', 'Create site example.test', [], 1, $user);

        $siteService = $this->createMock(SiteService::class);
        $siteService->expects($this->once())
            ->method('createSite')
            ->willReturn(Site::factory()->make());

        (new CreateSiteJob(['domain' => 'example.test'], $user->id, $task->id))
            ->handle($siteService, $service);

        $this->assertDatabaseHas('long_tasks', [
            'id' => $task->id,
            'status' => 'done',
            'done' => 1,
        ]);
    }

    public function test_cancelled_job_does_not_create_the_site(): void
    {
        Event::fake([SiteCreatedByJob::class]);

        $user = User::factory()->create();
        $service = app(LongTaskService::class);
        $task = $service->start('site.create', 'Create site example.test', [], 1, $user);
        $service->cancel($task, $user);

        $siteService = $this->createMock(SiteService::class);
        $siteService->expects($this->never())->method('createSite');

        (new CreateSiteJob(['domain' => 'example.test'], $user->id, $task->id))
            ->handle($siteService, $service);

        $this->assertDatabaseHas('long_tasks', [
            'id' => $task->id,
            'status' => 'cancelled',
            'done' => 0,
        ]);
    }
}
