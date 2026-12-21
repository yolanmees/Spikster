<?php

namespace App\Livewire\Email;

use App\Models\Site;
use App\Services\EmailDeliveryTestService;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

class EmailDeliveryTest extends Component
{
    public Site $site;

    public string $recipient = '';

    public string $message = '';

    public bool $error = false;

    public bool $isSending = false;

    /**
     * Mount the component.
     */
    public function mount(Site $site): void
    {
        $this->site = $site;
        $this->recipient = auth()->user()?->email ?: '';
    }

    /**
     * Send a test message to the entered address.
     */
    public function sendTestEmail(EmailDeliveryTestService $service): void
    {
        $this->validateOnly('recipient', [
            'recipient' => 'required|email|max:255',
        ]);

        $this->reset('message', 'error');
        $this->isSending = true;

        try {
            $service->send($this->site, $this->recipient);
            $this->message = 'Test email sent.';
        } catch (Throwable) {
            $this->error = true;
            $this->message = 'Could not send the test email. Check your mail settings.';
        } finally {
            $this->isSending = false;
        }
    }

    /**
     * Render the component.
     */
    public function render(): View
    {
        return view('livewire.email.email-delivery-test');
    }
}
