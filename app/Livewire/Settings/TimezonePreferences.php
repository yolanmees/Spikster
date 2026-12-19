<?php

namespace App\Livewire\Settings;

use App\Models\User;
use App\Services\UserTimezoneService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

class TimezonePreferences extends Component
{
    public string $timezone = UserTimezoneService::DEFAULT_TIMEZONE;

    public function mount(): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            $this->timezone = app(UserTimezoneService::class)->forUser($user);
        }
    }

    public function save(): void
    {
        $this->validate([
            'timezone' => [
                'required',
                'string',
                Rule::in(array_keys(app(UserTimezoneService::class)->options())),
            ],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $service = app(UserTimezoneService::class);
        $service->save($user, $this->timezone);
        $service->apply($user->fresh());

        session()->flash('message', 'Timezone saved.');
    }

    public function render(): View
    {
        return view('livewire.settings.timezone-preferences', [
            'timezones' => app(UserTimezoneService::class)->options(),
        ]);
    }
}
