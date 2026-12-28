<?php

namespace App\Notifications;

use App\Models\CronJobExecution;
use App\Models\Server;
use App\Models\User;
use App\Services\UserNotificationPreferenceService;
use App\Services\UserNotificationTemplateService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CronJobFailedNotification extends Notification
{
    use Queueable;

    public CronJobExecution $execution;

    /**
     * Create a new notification instance.
     */
    public function __construct(CronJobExecution $execution)
    {
        $this->execution = $execution;
    }

    /**
     * Get the notification's delivery channels.
     */
    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = [];

        if (app(UserNotificationPreferenceService::class)->allows($notifiable, UserNotificationPreferenceService::CRON_FAILED)) {
            $channels[] = 'mail';
        }

        $channels[] = 'database';

        return $channels;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $cronJob = $this->execution->cronJob;
        if (! $cronJob) {
            return new MailMessage;
        }
        $server = $cronJob->server;
        if (! $server) {
            $server = new Server;
        }
        $text = app(UserNotificationTemplateService::class)->render(
            UserNotificationTemplateService::CRON_FAILED,
            ['description' => $cronJob->description ?: $cronJob->command],
            $notifiable instanceof User ? $notifiable : null
        );

        return (new MailMessage)
            ->error()
            ->subject($text['subject'])
            ->line($text['intro'])
            ->line('**Server:** '.$server->name.' ('.$server->ip.')')
            ->line('**Description:** '.($cronJob->description ?: 'No description'))
            ->line('**Command:** `'.$cronJob->command.'`')
            ->line('**Exit Code:** '.$this->execution->exit_code)
            ->line('**Duration:** '.$this->execution->formatted_duration)
            ->line('**Started:** '.$this->execution->started_at->format('Y-m-d H:i:s'))
            ->when($this->execution->error_output, function ($mail) {
                return $mail->line('**Error Output:**')
                    ->line('```')
                    ->line(substr((string) $this->execution->error_output, 0, 500))
                    ->line('```');
            })
            ->action('View Execution Details', url('/servers/'.$server->server_id.'/cron'));
    }

    /**
     * Get the array representation of the notification.
     */
    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'execution_id' => $this->execution->id,
            'cron_job_id' => $this->execution->cron_job_id,
            'server_id' => $this->execution->cronJob?->server_id,
            'command' => $this->execution->cronJob?->command,
            'exit_code' => $this->execution->exit_code,
            'started_at' => $this->execution->started_at,
        ];
    }
}
