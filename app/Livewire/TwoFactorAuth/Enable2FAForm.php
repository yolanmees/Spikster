<?php

namespace App\Livewire\TwoFactorAuth;

use App\Services\TwoFactorAuthService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Livewire\Component;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Enable2FAForm extends Component
{
    public int $step = 1; // 1: Generate QR, 2: Verify and Enable

    public ?string $secret = null;

    public ?string $qrCode = null;

    public string $verificationCode = '';

    public ?string $recoveryEmail = null;

    /** @var array<int, string> */
    public $backupCodes = [];

    public bool $showBackupCodes = false;

    /** @var array<string, string> */
    protected $rules = [
        'verificationCode' => 'required|string|size:6',
        'recoveryEmail' => 'nullable|email',
    ];

    protected TwoFactorAuthService $twoFactorService;

    public function boot(TwoFactorAuthService $twoFactorService): void
    {
        $this->twoFactorService = $twoFactorService;
    }

    public function mount(): ?RedirectResponse
    {
        // Check if 2FA is already enabled
        $user = auth()->user();
        if ($user && $this->twoFactorService->has2FAEnabled($user)) {
            session()->flash('error', '2FA is already enabled for your account.');

            return redirect()->route('settings.profile');
        }

        return null;
    }

    public function generateSecret(): void
    {
        try {
            $user = auth()->user();
            if (! $user) {
                return;
            }
            $this->secret = $this->twoFactorService->generateSecret();
            $this->qrCode = $this->twoFactorService->getQRCode($user, $this->secret);
            $this->step = 2;

            session()->flash('message', 'Scan the QR code with your authenticator app.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to generate QR code: '.$e->getMessage());
        }
    }

    public function enable2FA(): void
    {
        $this->validate();

        try {
            // Verify the code before enabling
            $google2fa = new Google2FA;
            $valid = $google2fa->verifyKey((string) $this->secret, $this->verificationCode);

            if (! $valid) {
                session()->flash('error', 'Invalid verification code. Please try again.');

                return;
            }

            $user = auth()->user();
            if (! $user) {
                return;
            }
            $this->twoFactorService->enable2FA($user, (string) $this->secret, $this->recoveryEmail);
            $this->backupCodes = $this->twoFactorService->generateBackupCodes($user);

            $this->showBackupCodes = true;
            $this->step = 3;

            session()->flash('message', '2FA has been enabled successfully! Please save your backup codes.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to enable 2FA: '.$e->getMessage());
        }
    }

    public function downloadBackupCodes(): StreamedResponse
    {
        $content = "Spikster 2FA Backup Codes\n";
        $content .= 'Generated: '.now()->format('Y-m-d H:i:s')."\n";
        $user = auth()->user();
        $content .= 'User: '.($user->email ?? '')."\n\n";
        $content .= "IMPORTANT: Keep these codes in a safe place.\n";
        $content .= "Each code can only be used once.\n\n";

        foreach ($this->backupCodes as $code) {
            $content .= $code."\n";
        }

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, 'spikster-2fa-backup-codes-'.now()->format('Y-m-d').'.txt');
    }

    public function finish(): RedirectResponse
    {
        session()->flash('success', '2FA has been successfully configured.');

        return redirect()->route('settings.profile');
    }

    public function render(): View
    {
        return view('livewire.two-factor-auth.enable2-f-a-form');
    }
}
