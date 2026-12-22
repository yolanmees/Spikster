<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class QuarantineManager extends Component
{
    public Site $site;

    public string $filter = '';

    /** @var array<int, mixed> */
    public array $messages = [];

    public string $message = '';

    public string $detail = '';

    public function mount(Site $site): void
    {
        $this->site = $site;
    }

    public function search(RemoteDaemonService $daemon): void
    {
        $this->authorize('manageEmail', $this->site);

        $filter = mb_substr((string) preg_replace('/[^\w@.\-]/', '', $this->filter), 0, 128);

        try {
            if (! $this->site->server) {
                return;
            }
            $result = $daemon->send($this->site->server, 'email.quarantine-list', [
                'domain' => $this->site->domain,
                'filter' => $filter,
            ]);
        } catch (Throwable) {
            $this->messages = [];
            $this->message = 'Could not load quarantined messages.';

            return;
        }

        $messages = json_decode((string) ($result['output'] ?? ''), true);
        $this->messages = is_array($messages) ? $messages : [];
        $this->message = $this->messages === [] ? 'No quarantined messages found.' : '';
    }

    public function view(string $id, RemoteDaemonService $daemon): void
    {
        $this->authorize('manageEmail', $this->site);

        if (! $this->validId($id)) {
            $this->message = 'Invalid quarantine ID format.';

            return;
        }

        try {
            if (! $this->site->server) {
                return;
            }
            $result = $daemon->send($this->site->server, 'email.quarantine-view', ['id' => $id]);
        } catch (Throwable) {
            $this->message = 'Could not view the message.';

            return;
        }

        $this->detail = ($result['success'] ?? false) ? (string) ($result['output'] ?? '') : '';
        if ($this->detail === '') {
            $this->message = 'Could not view the message.';
        }
    }

    public function close(): void
    {
        $this->detail = '';
    }

    public function release(string $id, RemoteDaemonService $daemon): void
    {
        $this->changeState($id, 'email.quarantine-release', 'Message released.', $daemon);
    }

    public function remove(string $id, RemoteDaemonService $daemon): void
    {
        $this->changeState($id, 'email.quarantine-delete', 'Message deleted.', $daemon);
    }

    private function changeState(string $id, string $action, string $success, RemoteDaemonService $daemon): void
    {
        $this->authorize('manageEmail', $this->site);

        if (! $this->validId($id)) {
            $this->message = 'Invalid quarantine ID format.';

            return;
        }

        try {
            if (! $this->site->server) {
                return;
            }
            $result = $daemon->send($this->site->server, $action, ['id' => $id]);
            $this->message = ($result['success'] ?? false) ? $success : 'Could not update the message.';
        } catch (Throwable) {
            $this->message = 'Could not update the message.';
        }

        $this->detail = '';
        $this->search($daemon);
    }

    private function validId(string $id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $id) && ! str_contains($id, '..');
    }

    public function render(): View
    {
        return view('livewire.email.quarantine-manager');
    }
}
