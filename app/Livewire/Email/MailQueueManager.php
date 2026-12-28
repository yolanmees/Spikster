<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\RemoteDaemonService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class MailQueueManager extends Component
{
    public Site $site;

    public string $filter = '';

    /** @var array<int, mixed> */
    public array $queue = [];

    public string $traceQueueId = '';

    /** @var array<int, mixed> */
    public array $trace = [];

    public string $message = '';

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
            $result = $daemon->send($this->site->server, 'email.queue-list', [
                'domain' => $this->site->domain,
                'filter' => $filter,
            ]);
        } catch (Throwable) {
            $this->queue = [];
            $this->message = 'Could not load the mail queue.';

            return;
        }

        $queue = json_decode((string) ($result['output'] ?? ''), true);
        $this->queue = is_array($queue) ? $queue : [];
        $this->message = $this->queue === [] ? 'No messages found.' : '';
    }

    public function hold(string $queueId, RemoteDaemonService $daemon): void
    {
        $this->changeState($queueId, 'email.queue-hold', 'Message held.', $daemon);
    }

    public function release(string $queueId, RemoteDaemonService $daemon): void
    {
        $this->changeState($queueId, 'email.queue-release', 'Message released.', $daemon);
    }

    public function trace(string $queueId, RemoteDaemonService $daemon): void
    {
        $this->authorize('manageEmail', $this->site);

        if (! preg_match('/^[A-F0-9]{6,32}$/i', $queueId)) {
            $this->message = 'Invalid queue ID format.';

            return;
        }

        try {
            if (! $this->site->server) {
                return;
            }
            $result = $daemon->send($this->site->server, 'email.queue-trace', ['queue_id' => $queueId]);
        } catch (Throwable) {
            $this->trace = [];
            $this->message = 'Could not load the message trace.';

            return;
        }

        $lines = json_decode((string) ($result['output'] ?? ''), true);
        $this->traceQueueId = $queueId;
        $this->trace = ($result['success'] ?? false) && is_array($lines) ? $lines : [];
        $this->message = $this->trace === [] ? 'No trace lines found.' : '';
    }

    private function changeState(string $queueId, string $action, string $success, RemoteDaemonService $daemon): void
    {
        $this->authorize('manageEmail', $this->site);

        if (! preg_match('/^[A-F0-9]{6,32}$/i', $queueId)) {
            $this->message = 'Invalid queue ID format.';

            return;
        }

        try {
            if (! $this->site->server) {
                return;
            }
            $result = $daemon->send($this->site->server, $action, ['queue_id' => $queueId]);
            $this->message = ($result['success'] ?? false) ? $success : 'Could not update the message.';
        } catch (Throwable) {
            $this->message = 'Could not update the message.';
        }

        $this->search($daemon);
    }

    public function render(): View
    {
        return view('livewire.email.mail-queue-manager');
    }
}
