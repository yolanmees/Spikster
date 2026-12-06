<?php

namespace Tests\Feature;

use App\Models\CronJob;
use App\Models\CronJobExecution;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Notifications\CronJobFailedNotification;
use App\Notifications\SiteDeployFailedNotification;
use App\Services\UserNotificationTemplateService;
use Tests\TestCase;

class NotificationTemplateRenderingTest extends TestCase
{
    public function test_cron_mail_uses_the_saved_subject_and_first_line(): void
    {
        $user = User::factory()->create([
            'email_notification_templates' => [
                UserNotificationTemplateService::CRON_FAILED => [
                    'subject' => 'Urgent: {description} failed',
                    'intro' => 'The nightly job needs attention.',
                ],
            ],
        ]);

        $mail = (new CronJobFailedNotification($this->execution('backup.sh')))->toMail($user);

        $this->assertSame('Urgent: backup.sh failed', $mail->subject);
        $this->assertSame('The nightly job needs attention.', $mail->introLines[0]);
    }

    public function test_cron_mail_keeps_the_default_wording_for_another_user(): void
    {
        $user = User::factory()->create();

        $mail = (new CronJobFailedNotification($this->execution('backup.sh')))->toMail($user);

        $this->assertSame('Cron Job Failed: backup.sh', $mail->subject);
        $this->assertSame('A scheduled cron job has failed on your server.', $mail->introLines[0]);
    }

    public function test_deploy_mail_uses_the_saved_domain_placeholder(): void
    {
        $user = User::factory()->create([
            'email_notification_templates' => [
                UserNotificationTemplateService::DEPLOY_FAILED => [
                    'subject' => 'Release stopped for {domain}',
                    'intro' => 'No new code went live on {domain}.',
                ],
            ],
        ]);

        $mail = (new SiteDeployFailedNotification(Site::factory()->create(['domain' => 'example.com'])))->toMail($user);

        $this->assertSame('Release stopped for example.com', $mail->subject);
        $this->assertSame('No new code went live on example.com.', $mail->introLines[0]);
    }

    private function execution(string $description): CronJobExecution
    {
        $cronJob = CronJob::create([
            'server_id' => Server::factory()->create()->id,
            'command' => 'php artisan schedule:run',
            'schedule' => '* * * * *',
            'description' => $description,
        ]);

        return CronJobExecution::create([
            'cron_job_id' => $cronJob->id,
            'started_at' => now(),
            'status' => 'failed',
            'exit_code' => 1,
        ]);
    }
}
