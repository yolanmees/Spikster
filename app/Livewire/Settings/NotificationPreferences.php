<?php

namespace App\Livewire\Settings;

use App\Models\User;
use App\Services\UserNotificationPreferenceService;
use App\Services\UserNotificationTemplateService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class NotificationPreferences extends Component
{
    public bool $cronFailed = true;

    public bool $deployFailed = true;

    public string $cronSubject = '';

    public string $cronIntro = '';

    public string $deploySubject = '';

    public string $deployIntro = '';

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $preferences = app(UserNotificationPreferenceService::class)->forUser($user);
        $this->cronFailed = $preferences[UserNotificationPreferenceService::CRON_FAILED];
        $this->deployFailed = $preferences[UserNotificationPreferenceService::DEPLOY_FAILED];

        $templates = app(UserNotificationTemplateService::class)->forUser($user);
        $cron = $templates[UserNotificationTemplateService::CRON_FAILED];
        $deploy = $templates[UserNotificationTemplateService::DEPLOY_FAILED];
        $this->cronSubject = $cron['subject'];
        $this->cronIntro = $cron['intro'];
        $this->deploySubject = $deploy['subject'];
        $this->deployIntro = $deploy['intro'];
    }

    public function save(): void
    {
        $this->validate([
            'cronFailed' => 'boolean',
            'deployFailed' => 'boolean',
            'cronSubject' => 'required|string|max:'.UserNotificationTemplateService::SUBJECT_LIMIT,
            'cronIntro' => 'required|string|max:'.UserNotificationTemplateService::INTRO_LIMIT,
            'deploySubject' => 'required|string|max:'.UserNotificationTemplateService::SUBJECT_LIMIT,
            'deployIntro' => 'required|string|max:'.UserNotificationTemplateService::INTRO_LIMIT,
        ]);

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        app(UserNotificationPreferenceService::class)->save($user, [
            UserNotificationPreferenceService::CRON_FAILED => $this->cronFailed,
            UserNotificationPreferenceService::DEPLOY_FAILED => $this->deployFailed,
        ]);

        app(UserNotificationTemplateService::class)->save($user, [
            UserNotificationTemplateService::CRON_FAILED => [
                'subject' => $this->cronSubject,
                'intro' => $this->cronIntro,
            ],
            UserNotificationTemplateService::DEPLOY_FAILED => [
                'subject' => $this->deploySubject,
                'intro' => $this->deployIntro,
            ],
        ]);

        session()->flash('message', 'Email notification settings saved.');
    }

    public function render(): View
    {
        return view('livewire.settings.notification-preferences');
    }
}
