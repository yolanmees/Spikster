<?php

namespace Tests\Unit;

use App\Models\Site;
use App\Services\DaemonService;
use App\Services\SiteTerminalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class SiteTerminalServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_command_runs_in_the_site_folder(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.exec', $this->callback(fn (array $params): bool => $params['username'] === $site->username
                && $params['command'] === 'cd '.escapeshellarg($site->rootpath).' && pwd 2>&1'))
            ->willReturn(['output' => '/home/'.$site->username.'/'.$site->domain, 'success' => true]);

        $result = (new SiteTerminalService($daemon))->run($site, 'pwd');

        $this->assertSame('/home/'.$site->username.'/'.$site->domain, $result['output']);
        $this->assertTrue($result['success']);
    }

    public function test_command_runs_in_the_selected_subfolder(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.exec', $this->callback(fn (array $params): bool => $params['command']
                === 'cd '.escapeshellarg($site->rootpath.'/storage/logs').' && php artisan cache:clear 2>&1'))
            ->willReturn(['output' => 'Application cache cleared.', 'success' => true]);

        $result = (new SiteTerminalService($daemon))->run($site, 'php artisan cache:clear', 'storage/logs');

        $this->assertSame('Application cache cleared.', $result['output']);
    }

    public function test_allowed_command_can_run_in_a_pseudo_terminal(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.exec-pty', $this->callback(fn (array $params): bool => $params['username'] === $site->username
                && $params['path'] === $site->rootpath.'/storage/logs'
                && $params['command'] === 'php artisan --version'))
            ->willReturn(['output' => 'Laravel Framework 12.0.0', 'success' => true]);

        $result = (new SiteTerminalService($daemon))->run($site, 'php artisan --version', 'storage/logs', true);

        $this->assertSame('Laravel Framework 12.0.0', $result['output']);
        $this->assertTrue($result['success']);
    }

    public function test_pseudo_terminal_still_rejects_unlisted_commands(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');

        $this->expectException(InvalidArgumentException::class);

        (new SiteTerminalService($daemon))->run($site, 'bash', '', true);
    }

    public function test_shell_metacharacters_are_rejected(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');

        $this->expectException(InvalidArgumentException::class);

        (new SiteTerminalService($daemon))->run($site, 'pwd; rm -rf /');
    }

    public function test_unknown_command_is_rejected(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');

        $this->expectException(InvalidArgumentException::class);

        (new SiteTerminalService($daemon))->run($site, 'curl https://example.com');
    }

    public function test_parent_directory_is_rejected(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');

        $this->expectException(InvalidArgumentException::class);

        (new SiteTerminalService($daemon))->run($site, 'pwd', '../other-site');
    }

    public function test_long_command_is_rejected(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');

        $this->expectException(InvalidArgumentException::class);

        (new SiteTerminalService($daemon))->run($site, str_repeat('a', SiteTerminalService::MAX_COMMAND_LENGTH + 1));
    }

    public function test_long_output_is_capped(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn([
            'output' => str_repeat('x', SiteTerminalService::MAX_OUTPUT_LENGTH + 50),
            'success' => true,
        ]);

        $result = (new SiteTerminalService($daemon))->run($site, 'pwd');

        $this->assertStringEndsWith("\n... output truncated", $result['output']);
        $this->assertSame(SiteTerminalService::MAX_OUTPUT_LENGTH + strlen("\n... output truncated"), strlen($result['output']));
    }

    public function test_cd_resolves_against_current_folder_and_can_reset(): void
    {
        $daemon = $this->createMock(DaemonService::class);
        $terminal = new SiteTerminalService($daemon);

        $this->assertSame('storage', $terminal->resolveDirectory('', 'storage'));
        $this->assertSame('storage/logs', $terminal->resolveDirectory('storage', 'logs'));
        $this->assertSame('', $terminal->resolveDirectory('storage/logs', ''));
    }

    public function test_cd_parent_moves_up_inside_the_site_folder(): void
    {
        $terminal = new SiteTerminalService($this->createMock(DaemonService::class));

        $this->assertSame('storage', $terminal->resolveDirectory('storage/logs', '..'));
        $this->assertSame('storage/public', $terminal->resolveDirectory('storage/logs', '../public'));
        $this->assertSame('', $terminal->resolveDirectory('a/b/c', '../../..'));
    }

    public function test_cd_parent_cannot_escape_the_site_folder(): void
    {
        $terminal = new SiteTerminalService($this->createMock(DaemonService::class));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The site folder is the jail root.');

        $terminal->resolveDirectory('storage', '../../etc');
    }

    public function test_cd_rejects_parent_and_absolute_paths(): void
    {
        $terminal = new SiteTerminalService($this->createMock(DaemonService::class));

        $this->expectException(InvalidArgumentException::class);

        $terminal->resolveDirectory('storage', '/etc');
    }

    public function test_interactive_session_starts_in_the_chosen_folder(): void
    {
        $site = Site::factory()->create();
        $id = '0123456789abcdef0123456789abcdef';
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.pty-start', $this->callback(fn (array $params): bool => $params['username'] === $site->username
                && $params['path'] === $site->rootpath.'/storage/logs'))
            ->willReturn(['session_id' => $id, 'success' => true]);

        $result = (new SiteTerminalService($daemon))->startSession($site, 'storage/logs');

        $this->assertSame($id, $result['session_id']);
        $this->assertTrue($result['success']);
    }

    public function test_interactive_session_rejects_a_bad_session_id(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown terminal session.');

        (new SiteTerminalService($daemon))->readSession($site, '../other-session');
    }

    public function test_interactive_session_rejects_a_bad_start_reply(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn(['success' => true]);

        $this->expectException(InvalidArgumentException::class);

        (new SiteTerminalService($daemon))->startSession($site);
    }

    public function test_interactive_session_write_sends_only_allowed_commands(): void
    {
        $site = Site::factory()->create();
        $id = '0123456789abcdef0123456789abcdef';
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.pty-write', $this->callback(fn (array $params): bool => $params['session_id'] === $id
                && $params['username'] === $site->username
                && $params['command'] === 'php artisan --version'))
            ->willReturn(['success' => true]);

        $result = (new SiteTerminalService($daemon))->writeSession($site, $id, 'php artisan --version');

        $this->assertTrue($result['success']);
    }

    public function test_interactive_session_write_blocks_shell_input(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');

        $this->expectException(InvalidArgumentException::class);

        (new SiteTerminalService($daemon))->writeSession($site, '0123456789abcdef0123456789abcdef', 'pwd; id');
    }

    public function test_interactive_session_read_caps_output(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn([
            'output' => str_repeat('x', SiteTerminalService::MAX_OUTPUT_LENGTH + 50),
            'active' => true,
            'success' => true,
        ]);

        $result = (new SiteTerminalService($daemon))->readSession($site, '0123456789abcdef0123456789abcdef');

        $this->assertSame(SiteTerminalService::MAX_OUTPUT_LENGTH, strlen($result['output']));
        $this->assertTrue($result['active']);
    }

    public function test_interactive_session_stop_sends_the_daemon_action(): void
    {
        $site = Site::factory()->create();
        $id = '0123456789abcdef0123456789abcdef';
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.pty-stop', $this->callback(fn (array $params): bool => $params['session_id'] === $id
                && $params['username'] === $site->username))
            ->willReturn(['success' => true]);

        $result = (new SiteTerminalService($daemon))->stopSession($site, $id);

        $this->assertTrue($result['success']);
    }
}
