<?php

namespace App\Livewire\Settings;

use App\Models\User;
use App\Services\UserLocaleService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

class LanguagePreferences extends Component
{
    public string $locale = UserLocaleService::DEFAULT_LOCALE;

    public function mount(): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            $this->locale = app(UserLocaleService::class)->forUser($user);
        }
    }

    public function save(): void
    {
        $this->validate([
            'locale' => [
                'required',
                'string',
                Rule::in(array_keys(app(UserLocaleService::class)->options())),
            ],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $service = app(UserLocaleService::class);
        $service->save($user, $this->locale);
        $service->apply($user->fresh());

        session()->flash('message', __('preferences.saved'));
    }

    public function render(): View
    {
        return view('livewire.settings.language-preferences', [
            'locales' => app(UserLocaleService::class)->options(),
        ]);
    }
}
