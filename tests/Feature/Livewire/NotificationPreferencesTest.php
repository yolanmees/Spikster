<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Settings\NotificationPreferences;
use App\Models\User;
use App\Services\UserNotificationPreferenceService;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
{
    public function test_component_shows_saved_choices(): void
    {
        $user = User::factory()->create([
            'email_notification_preferences' => [
                UserNotificationPreferenceService::CRON_FAILED => false,
                UserNotificationPreferenceService::DEPLOY_FAILED => true,
            ],
        ]);

        $this->actingAs($user);

        Livewire::test(NotificationPreferences::class)
            ->assertSet('cronFailed', false)
            ->assertSet('deployFailed', true)
            ->assertSee('Email notifications');
    }

    public function test_save_updates_only_the_changed_choice(): void
    {
        $user = User::factory()->create([
            'email_notification_preferences' => [
                UserNotificationPreferenceService::CRON_FAILED => false,
                UserNotificationPreferenceService::DEPLOY_FAILED => true,
            ],
        ]);

        $this->actingAs($user);

        Livewire::test(NotificationPreferences::class)
            ->set('deployFailed', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([
            UserNotificationPreferenceService::CRON_FAILED => false,
            UserNotificationPreferenceService::DEPLOY_FAILED => false,
        ], $user->fresh()->email_notification_preferences);
    }

    public function test_component_shows_saved_email_templates(): void
    {
        $user = User::factory()->create([
            'email_notification_templates' => [
                'cron_failed' => [
                    'subject' => 'Cron alert: {description}',
                    'intro' => 'Check the job.',
                ],
            ],
        ]);

        $this->actingAs($user);

        Livewire::test(NotificationPreferences::class)
            ->assertSet('cronSubject', 'Cron alert: {description}')
            ->assertSet('cronIntro', 'Check the job.')
            ->assertSet('deploySubject', 'Deploy Failed: {domain}');
    }

    public function test_save_updates_email_templates(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(NotificationPreferences::class)
            ->set('cronSubject', 'Cron down: {description}')
            ->set('deployIntro', 'Please check the release.')
            ->call('save')
            ->assertHasNoErrors();

        $templates = $user->fresh()->email_notification_templates;

        $this->assertSame('Cron down: {description}', $templates['cron_failed']['subject']);
        $this->assertSame('Please check the release.', $templates['deploy_failed']['intro']);
    }
}
