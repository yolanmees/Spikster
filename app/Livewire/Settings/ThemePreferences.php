<?php

namespace App\Livewire\Settings;

use App\Models\User;
use App\Services\UserThemeService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

class ThemePreferences extends Component
{
    public string $theme = UserThemeService::DEFAULT_THEME;

    public function mount(): void
    {
        $user = Auth::user();

        if ($user instanceof User) {
            $this->theme = app(UserThemeService::class)->forUser($user);
        }
    }

    public function save(): void
    {
        $this->validate([
            'theme' => [
                'required',
                'string',
                Rule::in(array_keys(app(UserThemeService::class)->options())),
            ],
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        app(UserThemeService::class)->save($user, $this->theme);
    }

    public function render(): View
    {
        /** @var view-string $view */
        $view = 'livewire.settings.theme-preferences';

        return view()->make($view, [
            'themes' => app(UserThemeService::class)->options(),
        ]);
    }
}
