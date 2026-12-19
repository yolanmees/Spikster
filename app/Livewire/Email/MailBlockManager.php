<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\EmailSendBlockService;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Component;

class MailBlockManager extends Component
{
    public Site $site;

    public string $email = '';

    public string $reason = '';

    public int $minutes = 60;

    /** @var array<int, mixed> */
    public array $blocks = [];

    public string $message = '';

    public string $error = '';

    public function mount(Site $site, EmailSendBlockService $blocks): void
    {
        $this->site = $site;
        $this->blocks = $blocks->statusForSite($site);
    }

    public function block(EmailSendBlockService $blocks): void
    {
        $this->authorize('manageEmail', $this->site);

        $this->reset('message', 'error');

        $data = $this->validate([
            'email' => 'required|email|max:255',
            'reason' => 'nullable|string|max:255',
            'minutes' => 'required|integer|min:1|max:10080',
        ]);

        try {
            $blocks->block($this->site, [
                'email' => $data['email'],
                'reason' => $data['reason'],
                'minutes' => $data['minutes'],
            ]);
        } catch (InvalidArgumentException $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        $this->blocks = $blocks->statusForSite($this->site);
        $this->message = 'Mailbox blocked from sending.';
        $this->reset('email', 'reason');
    }

    public function unblock(int $id, EmailSendBlockService $blocks): void
    {
        $this->authorize('manageEmail', $this->site);

        $this->reset('message', 'error');
        $blocks->unblock($this->site, $id);
        $this->blocks = $blocks->statusForSite($this->site);
        $this->message = 'Mailbox released.';
    }

    public function render(): View
    {
        return view('livewire.email.mail-block-manager');
    }
}
