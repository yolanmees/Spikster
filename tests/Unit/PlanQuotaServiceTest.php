<?php

namespace Tests\Unit;

use App\Exceptions\PlanLimitException;
use App\Models\Database;
use App\Models\EmailAccount;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\PlanQuotaService;
use Tests\TestCase;

class PlanQuotaServiceTest extends TestCase
{
    public function test_usage_counts_sites_databases_and_mailboxes_of_the_customer(): void
    {
        $customer = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $customer->id]);
        $site = Site::factory()->create(['server_id' => $server->id]);
        Database::query()->create([
            'site_id' => $site->site_id,
            'user_id' => $customer->id,
            'database_name' => 'customer_db',
        ]);
        EmailAccount::query()->create([
            'site_id' => $site->id,
            'email' => 'user@'.$site->domain,
            'password' => 'secret',
        ]);

        $usage = app(PlanQuotaService::class)->usage($customer);

        $this->assertSame(['sites' => 1, 'databases' => 1, 'mailboxes' => 1], $usage);
    }

    public function test_check_allows_a_new_site_below_the_limit(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter', 'max_sites' => 2]);
        $customer = User::factory()->create(['hosting_plan_id' => $plan->id]);
        $server = Server::factory()->create(['user_id' => $customer->id]);
        Site::factory()->create(['server_id' => $server->id]);

        app(PlanQuotaService::class)->check($customer, 'sites');

        $this->expectNotToPerformAssertions();
    }

    public function test_check_stops_a_new_site_at_the_limit(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter', 'max_sites' => 1]);
        $customer = User::factory()->create(['hosting_plan_id' => $plan->id]);
        $server = Server::factory()->create(['user_id' => $customer->id]);
        Site::factory()->create(['server_id' => $server->id]);

        $this->expectException(PlanLimitException::class);
        $this->expectExceptionMessage('Plan limit reached for sites. Limit is 1.');

        app(PlanQuotaService::class)->check($customer, 'sites');
    }

    public function test_customer_without_plan_has_no_limit(): void
    {
        $customer = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $customer->id]);
        Site::factory()->count(3)->create(['server_id' => $server->id]);

        app(PlanQuotaService::class)->check($customer, 'sites');

        $this->assertNull(app(PlanQuotaService::class)->limits($customer)['max_sites']);
    }

    public function test_report_shows_plan_limits_usage_and_blocked_resources(): void
    {
        $plan = HostingPlan::query()->create([
            'name' => 'Small',
            'max_sites' => 1,
            'max_databases' => 2,
            'max_mailboxes' => 0,
        ]);
        $customer = User::factory()->create(['hosting_plan_id' => $plan->id]);
        $server = Server::factory()->create(['user_id' => $customer->id]);
        Site::factory()->create(['server_id' => $server->id]);

        $report = app(PlanQuotaService::class)->report($customer);

        $this->assertSame('Small', $report['plan']);
        $this->assertSame(1, $report['usage']['sites']);
        $this->assertSame(['sites', 'mailboxes'], $report['blocked']);
    }

    public function test_assert_can_change_plan_allows_a_plan_with_room_for_current_usage(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Starter', 'max_sites' => 2, 'max_mailboxes' => 0]);
        $customer = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $customer->id]);
        Site::factory()->create(['server_id' => $server->id]);

        app(PlanQuotaService::class)->assertCanChangePlan($customer, $plan);

        $this->expectNotToPerformAssertions();
    }

    public function test_assert_can_change_plan_refuses_a_downgrade_below_current_usage(): void
    {
        $plan = HostingPlan::query()->create(['name' => 'Small', 'max_sites' => 1]);
        $customer = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $customer->id]);
        Site::factory()->count(2)->create(['server_id' => $server->id]);

        $this->expectException(PlanLimitException::class);
        $this->expectExceptionMessage('Current usage exceeds the new plan: sites (2 > 1).');

        app(PlanQuotaService::class)->assertCanChangePlan($customer, $plan);
    }

    public function test_assert_can_change_plan_allows_removing_a_plan(): void
    {
        $customer = User::factory()->create();

        app(PlanQuotaService::class)->assertCanChangePlan($customer, null);

        $this->expectNotToPerformAssertions();
    }

    public function test_check_rejects_an_unknown_resource(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(PlanQuotaService::class)->check(User::factory()->create(), 'cpu');
    }
}
