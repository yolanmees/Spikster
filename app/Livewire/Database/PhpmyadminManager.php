<?php

namespace App\Livewire\Database;

use App\Models\Site;
use App\Services\DatabaseService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class PhpmyadminManager extends Component
{
    public Site $site;

    public string $message = '';

    public bool $error = false;

    public bool $isInstalling = false;

    public function mount(Site $site): void
    {
        $this->site = $site;
    }

    public function installPhpMyAdmin(DatabaseService $databaseService): void
    {
        $this->authorize('installPhpMyAdmin', $this->site);

        $this->reset('message', 'error');
        $this->isInstalling = true;

        try {
            $databaseService->installPhpMyAdmin($this->site);
            $this->message = 'phpMyAdmin install has been queued.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not queue the phpMyAdmin install.';
        } finally {
            $this->isInstalling = false;
        }
    }

    public function render(): View
    {
        return view('livewire.database.phpmyadmin-manager');
    }
}
