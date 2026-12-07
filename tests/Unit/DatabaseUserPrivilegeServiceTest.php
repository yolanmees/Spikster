<?php

namespace Tests\Unit;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\DatabaseUserLink;
use App\Models\Site;
use App\Models\User;
use App\Services\DatabaseUserPrivilegeService;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class DatabaseUserPrivilegeServiceTest extends TestCase
{
    private function link(string $privileges = 'all'): DatabaseUserLink
    {
        $site = Site::factory()->create();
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

    public function test_set_read_only_grants_select_and_saves_the_link(): void
    {
        config()->set('database.connections.mysql.password', 'secret-value');
        Process::fake(['*' => Process::result()]);
        $link = $this->link();

        $result = (new DatabaseUserPrivilegeService)->set($link, 'read');

        $this->assertTrue($result['success']);
        $this->assertSame('Database user rights updated.', $result['message']);
        $this->assertSame('read', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'REVOKE ALL PRIVILEGES ON `site_db`.* FROM \'site_user\'@\'localhost\''));
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT SELECT ON `site_db`.* TO \'site_user\'@\'localhost\''));
        Process::assertRan(fn ($process): bool => is_array($process->command)
            && $process->environment['MYSQL_PWD'] === 'secret-value'
            && ! in_array('secret-value', $process->command, true));
    }

    public function test_set_write_only_grants_write_rights_without_select(): void
    {
        Process::fake(['*' => Process::result()]);
        $link = $this->link('read');

        $result = (new DatabaseUserPrivilegeService)->set($link, 'write');

        $this->assertTrue($result['success']);
        $this->assertSame('write', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT INSERT, UPDATE, DELETE ON `site_db`.* TO \'site_user\'@\'localhost\''));
        Process::assertNotRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT SELECT'));
    }

    public function test_set_admin_grants_all_privileges(): void
    {
        Process::fake(['*' => Process::result()]);
        $link = $this->link('read');

        $result = (new DatabaseUserPrivilegeService)->set($link, 'admin');

        $this->assertTrue($result['success']);
        $this->assertSame('admin', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES ON `site_db`.* TO \'site_user\'@\'localhost\''));
        Process::assertNotRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT SELECT'));
    }

    public function test_set_all_grants_all_privileges(): void
    {
        Process::fake(['*' => Process::result()]);
        $link = $this->link('read');

        $result = (new DatabaseUserPrivilegeService)->set($link, 'all');

        $this->assertTrue($result['success']);
        $this->assertSame('all', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES ON `site_db`.* TO \'site_user\'@\'localhost\''));
        Process::assertNotRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT SELECT'));
    }

    public function test_grant_uses_the_rights_saved_on_a_new_link(): void
    {
        Process::fake(['*' => Process::result()]);
        $link = $this->link('write');

        $result = (new DatabaseUserPrivilegeService)->grant($link);

        $this->assertTrue($result['success']);
        $this->assertSame('Database user rights granted.', $result['message']);
        $this->assertSame('write', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT INSERT, UPDATE, DELETE ON `site_db`.* TO \'site_user\'@\'localhost\''));
        Process::assertNotRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES'));
    }

    public function test_grant_rejects_an_unknown_level_without_running_mysql(): void
    {
        Process::fake();
        $link = $this->link('root');

        $result = (new DatabaseUserPrivilegeService)->grant($link);

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid privilege level.', $result['message']);
        Process::assertNothingRan();
    }

    public function test_set_rejects_an_unknown_level_without_running_mysql(): void
    {
        Process::fake();
        $link = $this->link();

        $result = (new DatabaseUserPrivilegeService)->set($link, 'root');

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid privilege level.', $result['message']);
        $this->assertSame('all', $link->fresh()->privileges);
        Process::assertNothingRan();
    }

    public function test_failed_grant_restores_the_old_rights_and_keeps_the_link(): void
    {
        Process::fake([
            '*GRANT SELECT*' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(),
        ]);
        $link = $this->link();

        $result = (new DatabaseUserPrivilegeService)->set($link, 'read');

        $this->assertFalse($result['success']);
        $this->assertSame('Unable to change database user rights.', $result['message']);
        $this->assertSame('all', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES ON `site_db`.* TO \'site_user\'@\'localhost\''));
    }

    public function test_failed_write_grant_restores_admin_rights(): void
    {
        Process::fake([
            '*GRANT INSERT*' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(),
        ]);
        $link = $this->link('admin');

        $result = (new DatabaseUserPrivilegeService)->set($link, 'write');

        $this->assertFalse($result['success']);
        $this->assertSame('admin', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT ALL PRIVILEGES ON `site_db`.* TO \'site_user\'@\'localhost\''));
    }

    public function test_failed_flush_restores_the_old_rights_and_keeps_the_link(): void
    {
        Process::fake([
            '*FLUSH PRIVILEGES*' => Process::result(errorOutput: 'access denied', exitCode: 1),
            '*' => Process::result(),
        ]);
        $link = $this->link('read');

        $result = (new DatabaseUserPrivilegeService)->set($link, 'all');

        $this->assertFalse($result['success']);
        $this->assertSame('Unable to refresh database user rights.', $result['message']);
        $this->assertSame('read', $link->fresh()->privileges);
        Process::assertRan(fn ($process): bool => str_contains((string) ($process->command[4] ?? ''), 'GRANT SELECT ON `site_db`.* TO \'site_user\'@\'localhost\''));
    }
}
