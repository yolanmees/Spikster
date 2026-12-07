<?php

namespace App\Services;

use App\Models\User;

/**
 * Keeps the per user choice of which failures send an email.
 */
class UserNotificationPreferenceService
{
    public const CRON_FAILED = 'cron_failed';

    public const DEPLOY_FAILED = 'deploy_failed';

    /**
     * The failure events a user can control by email.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        return [
            self::CRON_FAILED => 'Cron job failures',
            self::DEPLOY_FAILED => 'Deploy failures',
        ];
    }

    /**
     * Email stays on by default, also for users with no saved choice.
     *
     * @return array<string, bool>
     */
    public function defaults(): array
    {
        return array_fill_keys(array_keys($this->options()), true);
    }

    /**
     * @return array<string, bool>
     */
    public function forUser(?User $user): array
    {
        $saved = $user?->email_notification_preferences;
        $preferences = $this->defaults();

        if (! is_array($saved)) {
            return $preferences;
        }

        foreach (array_keys($preferences) as $event) {
            if (array_key_exists($event, $saved)) {
                $preferences[$event] = (bool) $saved[$event];
            }
        }

        return $preferences;
    }

    /**
     * Unknown recipients and unknown events keep the old email behaviour.
     */
    public function allows(mixed $notifiable, string $event): bool
    {
        if (! $notifiable instanceof User || ! array_key_exists($event, $this->options())) {
            return true;
        }

        return $this->forUser($notifiable)[$event];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, bool>
     */
    public function save(User $user, array $values): array
    {
        $previous = $this->forUser($user);
        $preferences = [];

        foreach ($this->options() as $event => $label) {
            $preferences[$event] = array_key_exists($event, $values)
                ? (bool) $values[$event]
                : $previous[$event];
        }

        $user->update(['email_notification_preferences' => $preferences]);
        AuditService::logUpdate($user, [
            'email_notification_preferences' => $previous,
        ], 'Email notification preferences updated');

        return $preferences;
    }
}
