<?php

namespace Tests\Unit;

use App\Exceptions\PlanLimitException;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\DaemonService;
use App\Services\SiteService;
use Tests\TestCase;

class PlanQuotaSiteCreationTest extends TestCase
{
    public function test_site_creation_stops_before_the_daemon_when_the_plan_is_full(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter', 'max_sites' => 1]);
        $customer = User::factory()->create(['hosting_plan_id' => $plan->id]);
        $server = Server::factory()->create(['user_id' => $customer->id]);
        Site::factory()->create(['server_id' => $server->id]);

        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('createSite');
        $this->app->instance(DaemonService::class, $daemon);

        $this->expectException(PlanLimitException::class);

        (new SiteService)->createSite([
            'domain' => 'new-site.test',
            'server_id' => $server->id,
        ]);
    }
}
