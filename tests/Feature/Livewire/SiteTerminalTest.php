<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\Tools;
use App\Models\Site;
use App\Services\DaemonService;
use App\Services\SiteToolsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SiteTerminalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $tools = $this->createMock(SiteToolsService::class);
        $tools->method('detect')->willReturn([
            'type' => 'laravel',
            'framework' => 'laravel/framework',
            'version' => 'Laravel Framework 12.0.0',
            'artisan_path' => '/artisan',
            'has_env' => true,
            'has_queue' => true,
            'has_horizon' => false,
            'has_telescope' => false,
            'has_schedule' => true,
        ]);
        $this->app->instance(SiteToolsService::class, $tools);
    }

    public function test_terminal_tab_shows_the_command_box(): void
    {
        $site = Site::factory()->create();

        Livewire::test(Tools::class, ['site' => $site])
            ->assertSee('Site Terminal')
            ->assertSee('Shell features are blocked.')
            ->assertSee('Use a real terminal for allowed commands');
    }

    public function test_running_a_command_shows_daemon_output(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.exec', $this->callback(fn (array $params): bool => str_ends_with($params['command'], ' && pwd 2>&1')))
            ->willReturn(['output' => '/home/'.$site->username, 'success' => true]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('terminalCommand', 'pwd')
            ->call('runTerminal')
            ->assertSet('terminalOutput', '/home/'.$site->username);
    }

    public function test_real_terminal_option_runs_the_command_with_a_pty(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.exec-pty', $this->callback(fn (array $params): bool => $params['path'] === $site->rootpath
                && $params['command'] === 'pwd'))
            ->willReturn(['output' => $site->rootpath, 'success' => true]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('terminalPty', true)
            ->set('terminalCommand', 'pwd')
            ->call('runTerminal')
            ->assertSet('terminalOutput', $site->rootpath);
    }

    public function test_quick_command_runs_through_the_service(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.exec', $this->callback(fn (array $params): bool => str_ends_with($params['command'], ' && php -v 2>&1')))
            ->willReturn(['output' => 'PHP 8.4.1', 'success' => true]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->call('quickTerminal', 'php -v')
            ->assertSet('terminalCommand', 'php -v')
            ->assertSet('terminalOutput', 'PHP 8.4.1');
    }

    public function test_cd_changes_folder_without_calling_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('terminalCommand', 'cd storage')
            ->call('runTerminal')
            ->assertSet('terminalDirectory', 'storage')
            ->assertSet('terminalOutput', 'Now in storage.');
    }

    public function test_cd_parent_moves_up_without_calling_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('terminalDirectory', 'storage/logs')
            ->set('terminalCommand', 'cd ..')
            ->call('runTerminal')
            ->assertSet('terminalDirectory', 'storage')
            ->assertSet('terminalOutput', 'Now in storage.');
    }

    public function test_cd_above_the_jail_root_shows_an_error(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('terminalCommand', 'cd ..')
            ->call('runTerminal')
            ->assertSet('terminalOutput', 'The site folder is the jail root.');
    }

    public function test_blocked_command_shows_an_error_and_never_reaches_the_daemon(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->never())->method('send');
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('terminalCommand', 'rm -rf /')
            ->call('runTerminal')
            ->assertSet('terminalOutput', 'This command is not allowed in the site terminal.');
    }

    public function test_interactive_session_controls_are_shown(): void
    {
        $site = Site::factory()->create();

        Livewire::test(Tools::class, ['site' => $site])
            ->assertSee('Interactive Session')
            ->assertSee('Start session')
            ->assertSee('two minutes without input');
    }

    public function test_starting_an_interactive_session_stores_the_id(): void
    {
        $site = Site::factory()->create();
        $id = '0123456789abcdef0123456789abcdef';
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.pty-start', $this->callback(fn (array $params): bool => $params['path'] === $site->rootpath))
            ->willReturn(['session_id' => $id, 'success' => true]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->call('startTerminalSession')
            ->assertSet('sessionId', $id)
            ->assertSet('sessionActive', true)
            ->assertSet('sessionOutput', 'Session started. It closes after two minutes without input.');
    }

    public function test_sending_a_command_reads_the_session_output(): void
    {
        $site = Site::factory()->create();
        $id = '0123456789abcdef0123456789abcdef';
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturnCallback(fn (string $action): array => match ($action) {
            'site.pty-write' => ['success' => true],
            'site.pty-read' => ['output' => $site->rootpath, 'active' => true, 'success' => true],
            default => ['success' => false],
        });
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('sessionId', $id)
            ->set('sessionCommand', 'pwd')
            ->call('writeTerminalSession')
            ->assertSet('sessionOutput', $site->rootpath)
            ->assertSet('sessionCommand', '')
            ->assertSet('sessionActive', true);
    }

    public function test_ended_session_is_cleared_on_read(): void
    {
        $site = Site::factory()->create();
        $daemon = $this->createMock(DaemonService::class);
        $daemon->method('send')->willReturn([
            'output' => 'Session timed out.',
            'active' => false,
            'success' => true,
        ]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('sessionId', '0123456789abcdef0123456789abcdef')
            ->call('readTerminalSession')
            ->assertSet('sessionOutput', 'Session timed out.')
            ->assertSet('sessionId', '')
            ->assertSet('sessionActive', false);
    }

    public function test_stopping_an_interactive_session_clears_the_id(): void
    {
        $site = Site::factory()->create();
        $id = '0123456789abcdef0123456789abcdef';
        $daemon = $this->createMock(DaemonService::class);
        $daemon->expects($this->once())
            ->method('send')
            ->with('site.pty-stop', $this->callback(fn (array $params): bool => $params['session_id'] === $id))
            ->willReturn(['success' => true]);
        $this->app->instance(DaemonService::class, $daemon);

        Livewire::test(Tools::class, ['site' => $site])
            ->set('sessionId', $id)
            ->set('sessionActive', true)
            ->call('stopTerminalSession')
            ->assertSet('sessionId', '')
            ->assertSet('sessionActive', false)
            ->assertSet('sessionOutput', 'Session stopped.');
    }
}
