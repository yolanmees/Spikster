<?php

namespace Tests\Feature;

use App\Models\CronJobExecution;
use App\Models\Site;
use App\Models\User;
use App\Notifications\CronJobFailedNotification;
use App\Notifications\SiteDeployFailedNotification;
use App\Services\UserNotificationPreferenceService;
use Tests\TestCase;

class NotificationChannelPreferencesTest extends TestCase
{
    public function test_cron_failure_email_follows_the_user_choice(): void
    {
        $on = User::factory()->create();
        $off = User::factory()->create([
            'email_notification_preferences' => [
                UserNotificationPreferenceService::CRON_FAILED => false,
            ],
        ]);

        $notification = new CronJobFailedNotification(new CronJobExecution);

        $this->assertSame(['mail', 'database'], $notification->via($on));
        $this->assertSame(['database'], $notification->via($off));
        $this->assertSame(['mail', 'database'], $notification->via(new class {}));
    }

    public function test_deploy_failure_email_follows_the_user_choice(): void
    {
        $on = User::factory()->create();
        $off = User::factory()->create([
            'email_notification_preferences' => [
                UserNotificationPreferenceService::DEPLOY_FAILED => false,
            ],
        ]);

        $notification = new SiteDeployFailedNotification(new Site);

        $this->assertSame(['mail', 'database'], $notification->via($on));
        $this->assertSame(['database'], $notification->via($off));
    }
}
