<?php

namespace App\Livewire\Settings;

use App\Models\User;
use App\Services\UserNotificationPreferenceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class NotificationPreferences extends Component
{
    public bool $cronFailed = true;

    public bool $deployFailed = true;

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $preferences = app(UserNotificationPreferenceService::class)->forUser($user);
        $this->cronFailed = $preferences[UserNotificationPreferenceService::CRON_FAILED];
        $this->deployFailed = $preferences[UserNotificationPreferenceService::DEPLOY_FAILED];
    }

    public function save(): void
    {
        $this->validate([
            'cronFailed' => 'boolean',
            'deployFailed' => 'boolean',
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        app(UserNotificationPreferenceService::class)->save($user, [
            UserNotificationPreferenceService::CRON_FAILED => $this->cronFailed,
            UserNotificationPreferenceService::DEPLOY_FAILED => $this->deployFailed,
        ]);

        session()->flash('message', 'Email notification settings saved.');
    }

    public function render()
    {
        return view('livewire.settings.notification-preferences');
    }
}
