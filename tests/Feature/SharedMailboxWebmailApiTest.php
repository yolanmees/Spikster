<?php

namespace Tests\Feature;

use App\Models\EmailAccount;
use App\Models\EmailAccountShare;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class SharedMailboxWebmailApiTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $delegate;

    private Site $site;

    private EmailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->manager = User::factory()->create()->assignRole('Super Admin');
        $this->delegate = User::factory()->create();
        $this->site = Site::factory()->create(['domain' => 'example.test']);
        $this->account = EmailAccount::create([
            'site_id' => $this->site->id,
            'email' => 'info@example.test',
            'password' => 'secret123',
        ]);
    }

    public function test_delegate_can_get_a_webmail_url_for_a_shared_mailbox(): void
    {
        EmailAccountShare::create([
            'email_account_id' => $this->account->id,
            'user_id' => $this->delegate->id,
            'access' => 'read',
        ]);
        $headers = ['Authorization' => 'Bearer '.$this->delegate->createToken('webmail-test')->plainTextToken];

        $response = $this->postJson(
            "/api/sites/{$this->site->site_id}/email/accounts/{$this->account->id}/webmail",
            ['password' => 'panel-password'],
            $headers
        );

        $response->assertOk();
        $url = $response->json('data.webmail_url');
        $this->assertStringStartsWith('https://example.test/webmail?autologin=', $url);
        $token = decrypt(urldecode(explode('autologin=', $url, 2)[1]));
        $payload = json_decode(base64_decode($token), true);
        $this->assertSame('info@example.test*'.strtolower($this->delegate->email), $payload['email']);
        $this->assertSame($this->delegate->getAuthPassword(), $payload['password']);
    }

    public function test_user_without_a_share_cannot_get_a_webmail_url(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->delegate->createToken('webmail-test')->plainTextToken];

        $this->postJson(
            "/api/sites/{$this->site->site_id}/email/accounts/{$this->account->id}/webmail",
            ['password' => 'panel-password'],
            $headers
        )->assertForbidden();
    }
}
