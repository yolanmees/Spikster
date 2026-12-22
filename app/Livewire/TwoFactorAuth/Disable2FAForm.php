<?php

namespace App\Livewire\TwoFactorAuth;

use App\Services\TwoFactorAuthService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Livewire\Component;

class Disable2FAForm extends Component
{
    public string $verificationCode = '';

    public bool $confirmDisable = false;

    /** @var array<string, string> */
    protected $rules = [
        'verificationCode' => 'required|string',
    ];

    protected TwoFactorAuthService $twoFactorService;

    public function boot(TwoFactorAuthService $twoFactorService): void
    {
        $this->twoFactorService = $twoFactorService;
    }

    public function mount(): ?RedirectResponse
    {
        // Check if 2FA is enabled
        $user = auth()->user();
        if (! $user || ! $this->twoFactorService->has2FAEnabled($user)) {
            session()->flash('error', '2FA is not enabled for your account.');

            return redirect()->route('settings.profile');
        }

        return null;
    }

    public function disable2FA(): ?RedirectResponse
    {
        $this->validate();

        try {
            $user = auth()->user();
            if (! $user) {
                return null;
            }

            // Verify the code before disabling
            if (! $this->twoFactorService->verify2FA($user, $this->verificationCode)) {
                session()->flash('error', 'Invalid verification code. Please try again.');

                return null;
            }

            $this->twoFactorService->disable2FA($user);

            session()->flash('success', '2FA has been disabled successfully.');

            return redirect()->route('settings.profile');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to disable 2FA: '.$e->getMessage());

            return null;
        }
    }

    public function render(): View
    {
        return view('livewire.two-factor-auth.disable2-f-a-form');
    }
}
