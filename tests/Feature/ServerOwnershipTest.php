<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Policies\ServerPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_creator_becomes_owner(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $server = Server::factory()->create();

        $this->assertSame($user->id, $server->user_id);
        $this->assertSame($user->id, $server->fresh()->user_id);
    }

    public function test_explicit_owner_is_kept(): void
    {
        $creator = User::factory()->create();
        $owner = User::factory()->create();
        $this->actingAs($creator);

        $server = Server::factory()->create(['user_id' => $owner->id]);

        $this->assertSame($owner->id, $server->fresh()->user_id);
    }

    public function test_server_created_without_user_stays_unowned(): void
    {
        $server = Server::factory()->create();

        $this->assertNull($server->user_id);
        $this->assertNull($server->fresh()->user_id);
    }

    public function test_owner_can_use_policy_on_persisted_server(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create()->fresh();

        $this->assertTrue((new ServerPolicy)->view($user, $server));
    }

    public function test_deleting_owner_clears_server_owner(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create();

        $user->delete();

        $this->assertNull($server->fresh()->user_id);
    }
}
