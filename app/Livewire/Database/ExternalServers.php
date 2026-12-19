<?php

namespace App\Livewire\Database;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\ExternalDatabaseServer;
use App\Services\ExternalDatabaseServerService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Throwable;

class ExternalServers extends Component
{
    public string $name = '';

    public string $host = '';

    public int $port = 3306;

    public string $dbUsername = '';

    public string $password = '';

    public string $message = '';

    public bool $error = false;

    public function save(ExternalDatabaseServerService $service): void
    {
        $this->authorize('database.create');

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'host' => ['required', 'string', 'max:253'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'dbUsername' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string'],
        ]);

        $result = $service->create(
            (int) Auth::id(),
            $this->name,
            $this->host,
            $this->port,
            $this->dbUsername,
            $this->password
        );

        $this->error = ! $result['success'];
        $this->message = $result['message'];

        if ($result['success']) {
            $this->reset(['name', 'host', 'dbUsername', 'password']);
            $this->port = 3306;
        }
    }

    public function test(int $serverId, ExternalDatabaseServerService $service): void
    {
        $this->authorize('database.view');

        $server = ExternalDatabaseServer::where('user_id', Auth::id())->findOrFail($serverId);

        $this->reset('message', 'error');

        try {
            $result = $service->test($server);
            $this->error = ! $result['success'];
            $this->message = $result['message'];
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not reach this database server.';
        }
    }

    public function remove(int $serverId): void
    {
        $this->authorize('database.delete');

        $server = ExternalDatabaseServer::where('user_id', Auth::id())->findOrFail($serverId);

        if (
            Database::where('external_database_server_id', $serverId)->exists()
            || DatabaseUser::where('external_database_server_id', $serverId)->exists()
        ) {
            $this->error = true;
            $this->message = 'Remove the databases and users on this server first.';

            return;
        }

        $server->delete();

        $this->reset('message', 'error');
        $this->message = 'External database server removed.';
    }

    public function render(): View
    {
        return view('livewire.database.external-servers', [
            'servers' => ExternalDatabaseServer::where('user_id', Auth::id())->orderBy('name')->get(),
        ]);
    }
}
