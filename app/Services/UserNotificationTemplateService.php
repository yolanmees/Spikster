<?php

namespace App\Services;

use App\Models\User;

/**
 * Keeps the per user subject and first line of failure emails.
 * Placeholders in braces are filled with values from the event.
 */
class UserNotificationTemplateService
{
    public const CRON_FAILED = 'cron_failed';

    public const DEPLOY_FAILED = 'deploy_failed';

    public const SUBJECT_LIMIT = 120;

    public const INTRO_LIMIT = 500;

    /**
     * The default wording. Users can replace each part.
     *
     * @return array<string, array{subject: string, intro: string}>
     */
    public function defaults(): array
    {
        return [
            self::CRON_FAILED => [
                'subject' => 'Cron Job Failed: {description}',
                'intro' => 'A scheduled cron job has failed on your server.',
            ],
            self::DEPLOY_FAILED => [
                'subject' => 'Deploy Failed: {domain}',
                'intro' => 'A deployment has failed for your site.',
            ],
        ];
    }

    /**
     * @return array<string, array{subject: string, intro: string}>
     */
    public function forUser(?User $user): array
    {
        $templates = $this->defaults();
        $saved = $user?->email_notification_templates;

        if (! is_array($saved)) {
            return $templates;
        }

        foreach ($templates as $event => $parts) {
            $values = $saved[$event] ?? null;

            if (! is_array($values)) {
                continue;
            }

            foreach ($parts as $part => $default) {
                $value = $values[$part] ?? null;

                if (is_string($value) && trim($value) !== '') {
                    $templates[$event][$part] = $this->clean(
                        $value,
                        $part === 'subject' ? self::SUBJECT_LIMIT : self::INTRO_LIMIT
                    );
                }
            }
        }

        return $templates;
    }

    /**
     * Fill the saved template with values from the event.
     *
     * @param  array<string, mixed>  $values
     * @return array{subject: string, intro: string}
     */
    public function render(string $event, array $values, ?User $user): array
    {
        $templates = $this->forUser($user);

        if (! array_key_exists($event, $templates)) {
            return ['subject' => '', 'intro' => ''];
        }

        $template = $templates[$event];
        $replacements = [];

        foreach ($values as $key => $value) {
            $replacements['{'.$key.'}'] = is_scalar($value) ? (string) $value : '';
        }

        return [
            'subject' => $this->clean(strtr($template['subject'], $replacements), self::SUBJECT_LIMIT),
            'intro' => $this->clean(strtr($template['intro'], $replacements), self::INTRO_LIMIT),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, array{subject: string, intro: string}>
     */
    public function save(User $user, array $values): array
    {
        $previous = $this->forUser($user);
        $templates = [];

        foreach ($this->defaults() as $event => $parts) {
            $submitted = $values[$event] ?? [];
            $templates[$event] = [];

            foreach ($parts as $part => $default) {
                $value = is_array($submitted) ? ($submitted[$part] ?? null) : null;
                $limit = $part === 'subject' ? self::SUBJECT_LIMIT : self::INTRO_LIMIT;

                $templates[$event][$part] = is_string($value) && trim($value) !== ''
                    ? $this->clean($value, $limit)
                    : $previous[$event][$part];
            }
        }

        $user->update(['email_notification_templates' => $templates]);
        AuditService::logUpdate($user, [
            'email_notification_templates' => $previous,
        ], 'Email notification templates updated');

        return $templates;
    }

    /**
     * Keep templates as one line text within a safe length.
     */
    private function clean(string $value, int $limit): string
    {
        $value = preg_replace('/[\r\n\t]+/', ' ', strip_tags($value)) ?? '';

        return trim(mb_substr($value, 0, $limit));
    }
}
