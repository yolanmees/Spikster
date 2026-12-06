<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\UserNotificationPreferenceService;
use Tests\TestCase;

class UserNotificationPreferenceServiceTest extends TestCase
{
    public function test_email_is_on_by_default(): void
    {
        $service = new UserNotificationPreferenceService;

        $this->assertSame([
            UserNotificationPreferenceService::CRON_FAILED => true,
            UserNotificationPreferenceService::DEPLOY_FAILED => true,
        ], $service->forUser(null));
        $this->assertSame($service->defaults(), $service->forUser(User::factory()->create()));
    }

    public function test_for_user_keeps_saved_choices_and_ignores_unknown_events(): void
    {
        $user = User::factory()->create([
            'email_notification_preferences' => [
                UserNotificationPreferenceService::CRON_FAILED => false,
                'unknown_event' => false,
            ],
        ]);

        $this->assertSame([
            UserNotificationPreferenceService::CRON_FAILED => false,
            UserNotificationPreferenceService::DEPLOY_FAILED => true,
        ], (new UserNotificationPreferenceService)->forUser($user));
    }

    public function test_allows_only_blocks_a_saved_off_choice(): void
    {
        $service = new UserNotificationPreferenceService;
        $user = User::factory()->create([
            'email_notification_preferences' => [
                UserNotificationPreferenceService::CRON_FAILED => false,
            ],
        ]);

        $this->assertFalse($service->allows($user, UserNotificationPreferenceService::CRON_FAILED));
        $this->assertTrue($service->allows($user, UserNotificationPreferenceService::DEPLOY_FAILED));
        $this->assertTrue($service->allows($user, 'unknown_event'));
        $this->assertTrue($service->allows(null, UserNotificationPreferenceService::CRON_FAILED));
    }

    public function test_save_persists_choices_and_logs_old_values(): void
    {
        $user = User::factory()->create();

        $result = (new UserNotificationPreferenceService)->save($user, [
            UserNotificationPreferenceService::CRON_FAILED => false,
        ]);

        $this->assertSame([
            UserNotificationPreferenceService::CRON_FAILED => false,
            UserNotificationPreferenceService::DEPLOY_FAILED => true,
        ], $result);
        $this->assertSame($result, $user->fresh()->email_notification_preferences);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'description' => 'Email notification preferences updated',
        ]);
    }
}
