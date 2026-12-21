<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\SiteTerminalService;
use App\Services\SiteToolsService;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Component;

class Tools extends Component
{
    public Site $site;

    /** @var array<string, mixed> */
    public array $detection = [];

    public bool $detected = false;

    // Artisan
    public string $artisanCommand = '';

    public string $artisanOutput = '';

    /** @var list<string> */
    public array $quickCommands = [
        'cache:clear',
        'config:clear',
        'route:clear',
        'view:clear',
        'optimize:clear',
        'optimize',
        'migrate --force',
        'queue:restart',
        'schedule:run',
    ];

    // .env
    public string $envContent = '';

    public bool $editingEnv = false;

    // Log
    public string $logContent = '';

    public int $logLines = 50;

    // Maintenance
    public bool $maintenanceMode = false;

    public string $maintenanceSecret = '';

    // Queue
    public string $queueStatus = '';

    // Schedule
    public string $scheduleList = '';

    public bool $loading = true;

    // Site terminal
    public string $terminalCommand = '';

    public string $terminalDirectory = '';

    public string $terminalOutput = '';

    public bool $terminalPty = false;

    /** @var list<string> */
    public array $terminalQuickCommands = SiteTerminalService::QUICK_COMMANDS;

    public string $sessionId = '';

    public string $sessionCommand = '';

    public string $sessionOutput = '';

    public bool $sessionActive = false;

    public function mount(SiteToolsService $tools): void
    {
        $this->detection = $tools->detect($this->site);
        $this->detected = $this->detection['type'] === 'laravel';
    }

    public function runArtisan(SiteToolsService $tools): void
    {
        if (empty($this->artisanCommand)) {
            return;
        }

        $this->artisanOutput = '';
        $result = $tools->artisan($this->site, $this->artisanCommand);
        $this->artisanOutput = $result['output'] ?? 'Command failed';
    }

    public function quickArtisan(SiteToolsService $tools, string $command): void
    {
        $this->artisanCommand = $command;
        $this->artisanOutput = '';
        $result = $tools->artisan($this->site, $command);
        $this->artisanOutput = $result['output'] ?? 'Command failed';
    }

    public function loadEnv(SiteToolsService $tools): void
    {
        $content = $tools->readEnv($this->site);
        if ($content !== null) {
            $this->envContent = $content;
            $this->editingEnv = true;
        }
    }

    public function saveEnv(SiteToolsService $tools): void
    {
        if ($tools->writeEnv($this->site, $this->envContent)) {
            $this->editingEnv = false;
            $this->dispatch('env-saved');
        }
    }

    public function loadLog(SiteToolsService $tools): void
    {
        $result = $tools->tailLog($this->site, $this->logLines);
        $this->logContent = $result['content'];
    }

    public function toggleMaintenance(SiteToolsService $tools): void
    {
        $down = ! $this->maintenanceMode;
        $secret = $down ? $this->maintenanceSecret : '';
        $result = $tools->maintenanceMode($this->site, $down, $secret);
        $this->maintenanceMode = $down;
        $this->dispatch('maintenance-toggled');
    }

    public function loadQueueStatus(SiteToolsService $tools): void
    {
        $this->queueStatus = $tools->queueStatus($this->site);
    }

    public function loadSchedule(SiteToolsService $tools): void
    {
        $this->scheduleList = $tools->scheduleList($this->site);
    }

    public function runTerminal(SiteTerminalService $terminal): void
    {
        $command = trim($this->terminalCommand);

        if ($command === '') {
            return;
        }

        try {
            if (preg_match('/^cd(?:\s+(.*))?$/', $command, $matches) === 1) {
                $this->terminalDirectory = $terminal->resolveDirectory(
                    $this->terminalDirectory,
                    trim($matches[1] ?? '')
                );
                $this->terminalOutput = $this->terminalDirectory === ''
                    ? 'Now in the site root.'
                    : 'Now in '.$this->terminalDirectory.'.';

                return;
            }

            $result = $terminal->run($this->site, $command, $this->terminalDirectory, $this->terminalPty);
            $this->terminalOutput = $result['output'];
        } catch (InvalidArgumentException $exception) {
            $this->terminalOutput = $exception->getMessage();
        }
    }

    public function quickTerminal(string $command, SiteTerminalService $terminal): void
    {
        $this->terminalCommand = $command;
        $this->runTerminal($terminal);
    }

    public function startTerminalSession(SiteTerminalService $terminal): void
    {
        try {
            $result = $terminal->startSession($this->site, $this->terminalDirectory);
            $this->sessionId = $result['session_id'];
            $this->sessionActive = $result['success'];
            $this->sessionOutput = 'Session started. It closes after two minutes without input.';
        } catch (InvalidArgumentException $exception) {
            $this->sessionOutput = $exception->getMessage();
        }
    }

    public function writeTerminalSession(SiteTerminalService $terminal): void
    {
        if ($this->sessionId === '') {
            $this->sessionOutput = 'Start a session first.';

            return;
        }

        try {
            $terminal->writeSession($this->site, $this->sessionId, $this->sessionCommand);
            $this->sessionCommand = '';
            $this->readTerminalSession($terminal);
        } catch (InvalidArgumentException $exception) {
            $this->sessionOutput = $exception->getMessage();
        }
    }

    public function readTerminalSession(SiteTerminalService $terminal): void
    {
        if ($this->sessionId === '') {
            $this->sessionOutput = 'Start a session first.';

            return;
        }

        try {
            $result = $terminal->readSession($this->site, $this->sessionId);
            $this->sessionOutput = $result['output'];
            $this->sessionActive = $result['active'];

            if (! $result['active']) {
                $this->sessionId = '';
            }
        } catch (InvalidArgumentException $exception) {
            $this->sessionOutput = $exception->getMessage();
        }
    }

    public function stopTerminalSession(SiteTerminalService $terminal): void
    {
        if ($this->sessionId === '') {
            $this->sessionOutput = 'Start a session first.';

            return;
        }

        try {
            $terminal->stopSession($this->site, $this->sessionId);
            $this->sessionOutput = 'Session stopped.';
        } catch (InvalidArgumentException $exception) {
            $this->sessionOutput = $exception->getMessage();
        }

        $this->sessionId = '';
        $this->sessionActive = false;
    }

    public function render(): View
    {
        return view('livewire.site.tools');
    }
}
