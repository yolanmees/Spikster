<?php

namespace Tests\Unit;

use App\Jobs\Server\AllowRdpFirewallSSH;
use App\Models\Site;
use App\Services\RdpService;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class RdpServiceTest extends TestCase
{
    public function test_allow_firewall_dispatches_the_job_for_the_site(): void
    {
        Bus::fake();
        $site = Site::factory()->create();

        app(RdpService::class)->allowFirewall($site);

        Bus::assertDispatched(AllowRdpFirewallSSH::class, function (AllowRdpFirewallSSH $job) use ($site) {
            return $job->site->getKey() === $site->getKey();
        });
    }
}
