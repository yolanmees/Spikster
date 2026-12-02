<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\SetupToken;
use App\Models\User;
use App\Services\SetupWizardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SetupOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function token(): SetupToken
    {
        return SetupToken::create([
            'token' => 'setup-token-owner',
            'used' => false,
            'expires_at' => now()->addDay(),
        ]);
    }

    public function test_setup_controller_gives_initial_server_to_admin(): void
    {
        $admin = User::factory()->create(['email' => 'administrator@localhost']);
        $token = $this->token();

        $this->post(route('setup.complete', $token->token), [
            'name' => 'Boss',
            'email' => 'boss@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/login');

        $this->assertSame($admin->id, Server::firstOrFail()->user_id);
    }

    public function test_setup_wizard_gives_initial_server_to_created_admin(): void
    {
        Role::create(['name' => 'Super Admin', 'guard_name' => 'web']);
        $token = $this->token();
        $service = new SetupWizardService;

        $service->completeStep($token->token, 'admin_user', [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);
        $service->completeStep($token->token, 'server', ['ip' => '127.0.0.1']);

        $this->assertSame(User::firstOrFail()->id, Server::firstOrFail()->user_id);
    }
}
