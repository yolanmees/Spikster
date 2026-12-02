<?php

namespace Tests\Unit\Policies;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Policies\ServerPolicy;
use App\Policies\SitePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnershipPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_without_permission_can_view_and_update_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create();
        $server->user_id = $user->id;

        $policy = new ServerPolicy();

        $this->assertTrue($policy->view($user, $server));
        $this->assertTrue($policy->update($user, $server));
    }

    public function test_non_owner_without_permission_cannot_view_server(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create();
        $server->user_id = $other->id;

        $this->assertFalse((new ServerPolicy())->view($user, $server));
    }

    public function test_owner_without_permission_can_view_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create();
        $server->user_id = $user->id;
        $site = Site::factory()->forServer($server)->create();
        $site->setRelation('server', $server);

        $this->assertTrue((new SitePolicy())->view($user, $site));
        $this->assertTrue((new SitePolicy())->update($user, $site));
    }

    public function test_non_owner_without_permission_cannot_view_site(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create();
        $server->user_id = $other->id;
        $site = Site::factory()->forServer($server)->create();
        $site->setRelation('server', $server);

        $this->assertFalse((new SitePolicy())->view($user, $site));
    }

    public function test_panel_site_cannot_be_deleted_by_owner(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create();
        $server->user_id = $user->id;
        $site = Site::factory()->forServer($server)->panel()->create();
        $site->setRelation('server', $server);

        $this->assertFalse((new SitePolicy())->delete($user, $site));
    }
}
