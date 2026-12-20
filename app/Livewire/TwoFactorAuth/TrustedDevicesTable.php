<?php

namespace App\Livewire\TwoFactorAuth;

use App\Services\TwoFactorAuthService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class TrustedDevicesTable extends Component
{
    /** @var array<int, array<string, mixed>> */
    public $devices = [];

    protected TwoFactorAuthService $twoFactorService;

    public function boot(TwoFactorAuthService $twoFactorService): void
    {
        $this->twoFactorService = $twoFactorService;
    }

    public function mount(): void
    {
        $this->loadDevices();
    }

    public function loadDevices(): void
    {
        $this->devices = auth()->user()
            ->trustedDevices()
            ->active()
            ->orderBy('last_used_at', 'desc')
            ->get()
            ->toArray();
    }

    public function removeDevice(string $deviceId): void
    {
        try {
            $this->twoFactorService->removeTrustedDevice(auth()->user(), $deviceId);
            $this->loadDevices();
            session()->flash('message', 'Device removed successfully.');
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to remove device: '.$e->getMessage());
        }
    }

    public function cleanupExpired(): void
    {
        try {
            $count = $this->twoFactorService->cleanupExpiredDevices(auth()->user());
            $this->loadDevices();
            session()->flash('message', "Removed $count expired device(s).");
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to cleanup devices: '.$e->getMessage());
        }
    }

    public function render(): View
    {
        return view('livewire.two-factor-auth.trusted-devices-table');
    }
}
