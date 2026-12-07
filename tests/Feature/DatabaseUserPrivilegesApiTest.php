<?php

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\DatabaseUserLink;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseUserPrivilegesApiTest extends TestCase
{
    private function tokenHeaders(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return ['Authorization' => 'Bearer '.$user->createToken('db-rights-api')->plainTextToken];
    }

    private function link(Site $site, string $privileges = 'all'): DatabaseUserLink
    {
        $owner = User::factory()->create();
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

        return DatabaseUserLink::create([
            'database_id' => $database->id,
            'database_user_id' => $user->id,
            'privileges' => $privileges,
        ]);
    }

    private function url(Site $site, DatabaseUserLink $link): string
    {
        return "/api/sites/{$site->site_id}/databases/links/{$link->id}/privileges";
    }

    public function test_sets_write_rights(): void
    {
        Process::fake(['*' => Process::result()]);
        $site = Site::factory()->create();
        $link = $this->link($site);

        $response = $this->withHeaders($this->tokenHeaders())
            ->postJson($this->url($site, $link), ['privileges' => 'write']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Database user rights updated.')
            ->assertJsonPath('link_id', $link->id)
            ->assertJsonPath('privileges', 'write');
        $this->assertSame('write', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT INSERT, UPDATE, DELETE'));
    }

    public function test_sets_admin_rights(): void
    {
        Process::fake(['*' => Process::result()]);
        $site = Site::factory()->create();
        $link = $this->link($site, 'read');

        $this->withHeaders($this->tokenHeaders())
            ->postJson($this->url($site, $link), ['privileges' => 'admin'])
            ->assertOk()
            ->assertJsonPath('privileges', 'admin');

        $this->assertSame('admin', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES'));
    }

    public function test_rejects_unknown_rights_without_running_mysql(): void
    {
        Process::fake();
        $site = Site::factory()->create();
        $link = $this->link($site);

        $this->withHeaders($this->tokenHeaders())
            ->postJson($this->url($site, $link), ['privileges' => 'root'])
            ->assertStatus(422);

        $this->assertSame('all', $link->fresh()->privileges);
        Process::assertNothingRan();
    }

    public function test_reports_a_failed_grant_and_keeps_the_old_rights(): void
    {
        Process::fake([
            '*GRANT INSERT*' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(),
        ]);
        $site = Site::factory()->create();
        $link = $this->link($site, 'read');

        $this->withHeaders($this->tokenHeaders())
            ->postJson($this->url($site, $link), ['privileges' => 'write'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unable to change database user rights.');

        $this->assertSame('read', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT SELECT'));
    }

    public function test_requires_authentication(): void
    {
        $site = Site::factory()->create();
        $link = $this->link($site);
        Process::fake();

        $this->postJson($this->url($site, $link), ['privileges' => 'write'])
            ->assertUnauthorized();

        Process::assertNothingRan();
    }

    public function test_requires_database_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $link = $this->link($site);
        Process::fake();

        $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('no-permission')->plainTextToken])
            ->postJson($this->url($site, $link), ['privileges' => 'write'])
            ->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_refuses_a_link_on_another_site(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create();
        $link = $this->link($other);
        Process::fake();

        $this->withHeaders($this->tokenHeaders())
            ->postJson($this->url($site, $link), ['privileges' => 'write'])
            ->assertNotFound();

        $this->assertSame('all', $link->fresh()->privileges);
        Process::assertNothingRan();
    }
}
