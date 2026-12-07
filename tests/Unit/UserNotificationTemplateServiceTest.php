<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\UserNotificationTemplateService;
use Tests\TestCase;

class UserNotificationTemplateServiceTest extends TestCase
{
    public function test_defaults_apply_when_no_template_is_saved(): void
    {
        $service = new UserNotificationTemplateService;

        $this->assertSame($service->defaults(), $service->forUser(null));
        $this->assertSame($service->defaults(), $service->forUser(User::factory()->create()));
    }

    public function test_for_user_keeps_saved_parts_and_ignores_unknown_or_empty_parts(): void
    {
        $user = User::factory()->create([
            'email_notification_templates' => [
                UserNotificationTemplateService::CRON_FAILED => [
                    'subject' => 'Nightly job broke: {description}',
                    'intro' => '',
                ],
                UserNotificationTemplateService::DEPLOY_FAILED => [
                    'unknown' => 'ignored',
                ],
            ],
        ]);

        $templates = (new UserNotificationTemplateService)->forUser($user);

        $this->assertSame('Nightly job broke: {description}', $templates[UserNotificationTemplateService::CRON_FAILED]['subject']);
        $this->assertSame('A scheduled cron job has failed on your server.', $templates[UserNotificationTemplateService::CRON_FAILED]['intro']);
        $this->assertSame('Deploy Failed: {domain}', $templates[UserNotificationTemplateService::DEPLOY_FAILED]['subject']);
    }

    public function test_render_fills_placeholders_and_cleans_the_text(): void
    {
        $user = User::factory()->create([
            'email_notification_templates' => [
                UserNotificationTemplateService::CRON_FAILED => [
                    'subject' => "Check {description}\nnext line",
                    'intro' => 'Team <b>alert</b> for {description}',
                ],
            ],
        ]);

        $text = (new UserNotificationTemplateService)->render(
            UserNotificationTemplateService::CRON_FAILED,
            ['description' => 'backup.sh'],
            $user
        );

        $this->assertSame('Check backup.sh next line', $text['subject']);
        $this->assertSame('Team alert for backup.sh', $text['intro']);
    }

    public function test_render_uses_defaults_for_a_user_without_templates(): void
    {
        $text = (new UserNotificationTemplateService)->render(
            UserNotificationTemplateService::DEPLOY_FAILED,
            ['domain' => 'example.com'],
            null
        );

        $this->assertSame('Deploy Failed: example.com', $text['subject']);
        $this->assertSame('A deployment has failed for your site.', $text['intro']);
    }

    public function test_save_persists_templates_and_logs_the_old_values(): void
    {
        $user = User::factory()->create();

        $result = (new UserNotificationTemplateService)->save($user, [
            UserNotificationTemplateService::CRON_FAILED => [
                'subject' => 'Cron failed on {description}',
                'intro' => 'Please check the job.',
            ],
        ]);

        $this->assertSame('Cron failed on {description}', $result[UserNotificationTemplateService::CRON_FAILED]['subject']);
        $this->assertSame($result, $user->fresh()->email_notification_templates);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'description' => 'Email notification templates updated',
        ]);
    }
}
