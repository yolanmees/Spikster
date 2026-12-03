<?php

namespace App\Services;

use App\Models\User;

/**
 * Keeps the per user language choice and applies it to the current request.
 */
class UserLocaleService
{
    public const DEFAULT_LOCALE = 'en';

    /**
     * Languages offered in the panel.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        return [
            'en' => 'English',
            'nl' => 'Nederlands',
        ];
    }

    /**
     * Return a supported locale, or English for missing and invalid input.
     */
    public function normalize(?string $locale): string
    {
        if ($locale === null) {
            return self::DEFAULT_LOCALE;
        }

        $locale = trim($locale);

        if (! array_key_exists($locale, $this->options())) {
            return self::DEFAULT_LOCALE;
        }

        return $locale;
    }

    public function forUser(?User $user): string
    {
        return $this->normalize($user?->locale);
    }

    /**
     * Apply the user language to Laravel for this request.
     */
    public function apply(?User $user): void
    {
        $locale = $this->forUser($user);

        config()->set('app.locale', $locale);
        app()->setLocale($locale);
    }

    /**
     * Store the choice and record the old value in the audit log.
     */
    public function save(User $user, ?string $locale): string
    {
        $previous = $this->forUser($user);
        $normalized = $this->normalize($locale);

        $user->update(['locale' => $normalized]);
        AuditService::logUpdate($user, [
            'locale' => $previous,
        ], 'User language updated');

        return $normalized;
    }
}
