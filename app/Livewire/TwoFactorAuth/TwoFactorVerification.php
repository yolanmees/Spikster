<?php

namespace App\Livewire\TwoFactorAuth;

use Illuminate\Contracts\View\View;
use Livewire\Component;

class TwoFactorVerification extends Component
{
    public function render(): View
    {
        return view('livewire.two-factor-auth.two-factor-verification');
    }
}
