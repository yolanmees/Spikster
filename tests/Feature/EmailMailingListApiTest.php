<?php

namespace Tests\Feature;

use App\Models\EmailMailingList;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class EmailMailingListApiTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole('Super Admin');
        $this->headers = ['Authorization' => 'Bearer '.$user->createToken('list-test')->plainTextToken];
    }

    public function test_a_mailing_list_can_be_managed_through_the_api(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $url = "/api/sites/{$site->site_id}/email/mailing-lists";

        $this->postJson($url, [
            'address' => 'team@example.test',
            'members' => ['one@example.com', 'two@example.com'],
            'description' => 'Team mail',
        ], $this->headers)->assertCreated()
            ->assertJsonPath('list.address', 'team@example.test')
            ->assertJsonPath('list.members.1', 'two@example.com');

        $this->getJson($url, $this->headers)
            ->assertOk()
            ->assertJsonCount(1, 'lists')
            ->assertJsonPath('lists.0.description', 'Team mail');

        $id = EmailMailingList::firstOrFail()->id;

        $this->patchJson("{$url}/{$id}", [
            'address' => 'team@example.test',
            'members' => ['three@example.com'],
        ], $this->headers)->assertOk()
            ->assertJsonPath('list.members.0', 'three@example.com');

        $this->deleteJson("{$url}/{$id}", [], $this->headers)->assertOk();

        $this->assertSame(0, EmailMailingList::count());
    }

    public function test_a_foreign_address_is_rejected(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $this->postJson("/api/sites/{$site->site_id}/email/mailing-lists", [
            'address' => 'team@other.test',
            'members' => ['one@example.com'],
        ], $this->headers)->assertStatus(422)
            ->assertJsonValidationErrors('address');

        $this->assertSame(0, EmailMailingList::count());
    }

    public function test_mailing_list_routes_require_authentication(): void
    {
        $site = Site::factory()->create();

        $this->getJson("/api/sites/{$site->site_id}/email/mailing-lists")->assertUnauthorized();
        $this->postJson("/api/sites/{$site->site_id}/email/mailing-lists", [
            'address' => 'team@example.test',
            'members' => ['one@example.com'],
        ])->assertUnauthorized();
    }
}
