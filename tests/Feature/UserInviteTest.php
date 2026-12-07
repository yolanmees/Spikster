<?php

namespace Tests\Feature;

use App\Livewire\Settings\UserManagement;
use App\Models\User;
use App\Models\UserInvite;
use App\Services\UserInviteService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UserInviteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_invite_a_user_and_get_one_time_link(): void
    {
        $admin = User::factory()->create()->assignRole('Super Admin');
        $this->actingAs($admin);

        Livewire::test(UserManagement::class)
            ->set('name', 'New User')
            ->set('email', 'new@example.test')
            ->call('inviteUser')
            ->assertSet('inviteLink', fn (?string $link): bool => $link !== null && str_contains($link, '/invite/'));

        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertTrue(UserInvite::where('user_id', $user->id)->exists());
        $this->assertFalse(Hash::check('anything', $user->password));
    }

    public function test_invite_page_is_public_and_shows_the_email(): void
    {
        $user = User::factory()->create(['email' => 'invited@example.test']);
        $invite = app(UserInviteService::class)->invite($user, null);

        $this->get(route('invite.show', $invite->token))
            ->assertOk()
            ->assertSee('invited@example.test');
    }

    public function test_accept_sets_password_and_burns_the_link(): void
    {
        $user = User::factory()->create(['email' => 'invited@example.test']);
        $invite = app(UserInviteService::class)->invite($user, null);

        $this->post(route('invite.accept', $invite->token), [
            'name' => 'Invited User',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $invite->refresh();

        $this->assertSame('Invited User', $user->name);
        $this->assertTrue(Hash::check('new-password', $user->password));
        $this->assertNotNull($invite->used_at);
        $this->get(route('invite.show', $invite->token))->assertNotFound();
    }

    public function test_rejects_a_short_password(): void
    {
        $user = User::factory()->create();
        $invite = app(UserInviteService::class)->invite($user, null);

        $this->post(route('invite.accept', $invite->token), [
            'name' => 'Invited User',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
    }

    public function test_unknown_invite_returns_not_found(): void
    {
        $this->get(route('invite.show', 'missing-token'))->assertNotFound();
    }
}
