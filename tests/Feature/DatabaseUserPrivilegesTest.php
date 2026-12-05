<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\DatabaseUserLink;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseUserPrivilegesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    /** @return array{Database, DatabaseUser} */
    private function databaseAndUser(Site $site): array
    {
        $owner = $this->admin();

        $database = Database::create([
            'site_id' => $site->site_id,
            'user_id' => $owner->id,
            'database_name' => 'site_db',
        ]);

        $user = new DatabaseUser;
        $user->site_id = $site->site_id;
        $user->user_id = $owner->id;
        $user->username = 'site_user';
        $user->password = 'secret-value';
        $user->save();

        return [$database, $user];
    }

    private function link(Site $site, string $privileges = 'all'): DatabaseUserLink
    {
        [$database, $user] = $this->databaseAndUser($site);

        return DatabaseUserLink::create([
            'database_id' => $database->id,
            'database_user_id' => $user->id,
            'privileges' => $privileges,
        ]);
    }

    public function test_database_page_shows_user_rights_card(): void
    {
        $site = Site::factory()->create();
        $this->link($site, 'read');

        $this->actingAs($this->admin())
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee('Database User Rights')
            ->assertSee('site_user')
            ->assertSee('Read only');
    }

    public function test_database_page_shows_write_only_and_admin_choices(): void
    {
        $site = Site::factory()->create();
        $this->link($site, 'all');

        $this->actingAs($this->admin())
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee('Admin (all rights)')
            ->assertSee('Write only')
            ->assertSee('Read only');
    }

    public function test_admin_can_set_write_only_rights(): void
    {
        Process::fake(['*' => Process::result()]);
        $site = Site::factory()->create();
        $link = $this->link($site);

        $this->actingAs($this->admin())
            ->post(route('site.database.link.privileges', $site->site_id), [
                'link_id' => $link->id,
                'privileges' => 'write',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Database user rights updated.');

        $this->assertSame('write', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT INSERT, UPDATE, DELETE'));
    }

    public function test_admin_can_set_admin_rights(): void
    {
        Process::fake(['*' => Process::result()]);
        $site = Site::factory()->create();
        $link = $this->link($site, 'read');

        $this->actingAs($this->admin())
            ->post(route('site.database.link.privileges', $site->site_id), [
                'link_id' => $link->id,
                'privileges' => 'admin',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Database user rights updated.');

        $this->assertSame('admin', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES'));
    }

    public function test_admin_can_change_user_rights(): void
    {
        Process::fake(['*' => Process::result()]);
        $site = Site::factory()->create();
        $link = $this->link($site);

        $response = $this->actingAs($this->admin())
            ->post(route('site.database.link.privileges', $site->site_id), [
                'link_id' => $link->id,
                'privileges' => 'read',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', 'Database user rights updated.');
        $this->assertSame('read', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT SELECT'));
    }

    public function test_admin_cannot_change_rights_for_a_link_on_another_site(): void
    {
        Process::fake();
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $link = $this->link($other);

        $response = $this->actingAs($this->admin())
            ->post(route('site.database.link.privileges', $site->site_id), [
                'link_id' => $link->id,
                'privileges' => 'read',
            ]);

        $response->assertNotFound();
        $this->assertSame('all', $link->fresh()->privileges);
        Process::assertNothingRan();
    }

    public function test_unknown_rights_are_rejected(): void
    {
        Process::fake();
        $site = Site::factory()->create();
        $link = $this->link($site);

        $response = $this->actingAs($this->admin())
            ->post(route('site.database.link.privileges', $site->site_id), [
                'link_id' => $link->id,
                'privileges' => 'root',
            ]);

        $response->assertSessionHasErrors('privileges');
        $this->assertSame('all', $link->fresh()->privileges);
        Process::assertNothingRan();
    }

    public function test_database_page_offers_rights_when_linking_a_user(): void
    {
        $site = Site::factory()->create();

        $this->actingAs($this->admin())
            ->get(route('site.database', $site->site_id))
            ->assertOk()
            ->assertSee('Add User to Database')
            ->assertSee('name="username"', false)
            ->assertSee('name="privileges"', false)
            ->assertSee('<option value="write">Write only</option>', false);
    }

    public function test_admin_can_choose_rights_when_linking_a_user(): void
    {
        Process::fake(['*' => Process::result()]);
        $site = Site::factory()->create();
        [$database, $user] = $this->databaseAndUser($site);

        $this->actingAs($this->admin())
            ->post(route('site.database.create.link', $site->site_id), [
                'username' => $user->id,
                'database' => $database->id,
                'privileges' => 'read',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Linked.');

        $link = DatabaseUserLink::firstOrFail();
        $this->assertSame('read', $link->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT SELECT ON `site_db`.* TO \'site_user\'@\'localhost\''));
        Process::assertNotRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES'));
    }

    public function test_new_link_keeps_all_rights_when_no_choice_is_sent(): void
    {
        Process::fake(['*' => Process::result()]);
        $site = Site::factory()->create();
        [$database, $user] = $this->databaseAndUser($site);

        $this->actingAs($this->admin())
            ->post(route('site.database.create.link', $site->site_id), [
                'username' => $user->id,
                'database' => $database->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Linked.');

        $this->assertSame('all', DatabaseUserLink::firstOrFail()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES'));
    }

    public function test_unknown_rights_on_a_new_link_are_rejected(): void
    {
        Process::fake();
        $site = Site::factory()->create();
        [$database, $user] = $this->databaseAndUser($site);

        $this->actingAs($this->admin())
            ->post(route('site.database.create.link', $site->site_id), [
                'username' => $user->id,
                'database' => $database->id,
                'privileges' => 'root',
            ])
            ->assertSessionHasErrors('privileges');

        $this->assertSame(0, DatabaseUserLink::count());
        Process::assertNothingRan();
    }

    public function test_failed_grant_does_not_leave_a_new_link(): void
    {
        Process::fake([
            '*GRANT SELECT*' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(),
        ]);
        $site = Site::factory()->create();
        [$database, $user] = $this->databaseAndUser($site);

        $this->actingAs($this->admin())
            ->post(route('site.database.create.link', $site->site_id), [
                'username' => $user->id,
                'database' => $database->id,
                'privileges' => 'read',
            ])
            ->assertRedirect()
            ->assertSessionHas('failed', 'Unable to set database user rights.');

        $this->assertSame(0, DatabaseUserLink::count());
    }
}
