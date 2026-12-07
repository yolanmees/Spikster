<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class PasskeyApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('app.url', 'https://panel.example.com');
    }

    public function test_login_page_offers_a_passkey_button(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in with a passkey')
            ->assertSee('passkeyLogin');
    }

    public function test_guest_can_get_a_login_challenge(): void
    {
        $this->getJson('/passkeys/login/options')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['publicKey' => ['challenge', 'rpId', 'timeout']]]);
    }

    public function test_authenticated_user_can_list_register_options_and_remove_passkeys(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->getJson('/passkeys')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data');

        $this->getJson('/passkeys/register/options')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.publicKey.rp.id', 'panel.example.com')
            ->assertJsonPath('data.publicKey.user.name', $user->email);

        $passkey = $user->passkeys()->create([
            'credential_id' => 'stored-credential',
            'public_key' => 'unused-in-this-test',
            'name' => 'Laptop',
        ]);

        $this->getJson('/passkeys')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Laptop');

        $this->deleteJson('/passkeys/'.$passkey->id)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(0, $user->passkeys()->count());
    }

    public function test_user_cannot_remove_another_users_passkey(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $passkey = $owner->passkeys()->create([
            'credential_id' => 'owned-credential',
            'public_key' => 'unused-in-this-test',
            'name' => 'Laptop',
        ]);

        $this->actingAs($other)
            ->deleteJson('/passkeys/'.$passkey->id)
            ->assertNotFound();

        $this->assertSame(1, $owner->passkeys()->count());
    }

    public function test_registration_without_a_challenge_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/passkeys/register', [
                'name' => 'Laptop',
                'response' => ['clientDataJSON' => 'e30', 'authenticatorData' => 'e30'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_guest_login_without_a_challenge_is_rejected(): void
    {
        $this->postJson('/passkeys/login', [
            'response' => ['clientDataJSON' => 'e30', 'authenticatorData' => 'e30', 'signature' => 'e30'],
        ])->assertStatus(422)->assertJsonPath('success', false);
    }
}
