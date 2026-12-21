<?php

namespace App\Livewire\TwoFactorAuth;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class BackupCodesDisplay extends Component
{
    public function render(): View
    {
        return view('livewire.two-factor-auth.backup-codes-display');
    }
}
