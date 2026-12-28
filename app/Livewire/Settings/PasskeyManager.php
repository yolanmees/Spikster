<?php

namespace App\Livewire\Settings;

use App\Services\AuditService;
use App\Services\PasskeyService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PasskeyManager extends Component
{
    /** @var array<int, array<string, mixed>> */
    public array $passkeys = [];

    public string $name = '';

    /** @var array<string, mixed>|null */
    public ?array $options = null;

    protected PasskeyService $passkeyService;

    public function boot(PasskeyService $passkeyService): void
    {
        $this->passkeyService = $passkeyService;
    }

    public function mount(): void
    {
        $this->loadPasskeys();
    }

    public function startRegistration(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }
        $this->options = $this->passkeyService->registrationOptions($user, app('session.store'));
    }

    public function finishRegistration(string $response): void
    {
        $decoded = json_decode($response, true);
        if (! is_array($decoded)) {
            session()->flash('error', 'The browser response was not valid.');

            return;
        }

        try {
            $user = auth()->user();
            if (! $user) {
                return;
            }
            $passkey = $this->passkeyService->register($decoded, $user, app('session.store'), $this->name);
            AuditService::log('passkey.registered', $passkey, 'Passkey registered: '.$passkey->name);
            $this->options = null;
            $this->name = '';
            $this->loadPasskeys();
            session()->flash('message', 'Passkey added.');
        } catch (\InvalidArgumentException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function remove(int $passkeyId): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }
        $passkey = $user->passkeys()->findOrFail($passkeyId);
        AuditService::log('passkey.removed', $passkey, 'Passkey removed: '.$passkey->name);
        $passkey->delete();
        $this->loadPasskeys();
        session()->flash('message', 'Passkey removed.');
    }

    public function render(): View
    {
        return view('livewire.settings.passkey-manager');
    }

    private function loadPasskeys(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }
        $this->passkeys = $user->passkeys()
            ->get(['id', 'name', 'last_used_at', 'created_at'])
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'last_used_at' => $passkey->last_used_at?->format('Y-m-d H:i'),
            ])->all();
    }
}
