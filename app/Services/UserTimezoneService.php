<?php

namespace App\Services;

use App\Models\User;
use DateTimeZone;

/**
 * Keeps the per user timezone choice and applies it to the current request.
 */
class UserTimezoneService
{
    public const DEFAULT_TIMEZONE = 'UTC';

    /**
     * All IANA timezones supported by PHP, sorted by identifier.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        $zones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
        sort($zones);

        $options = [];
        foreach ($zones as $zone) {
            $options[$zone] = $zone;
        }

        return $options;
    }

    /**
     * Return a valid IANA timezone, or UTC for missing and invalid input.
     */
    public function normalize(?string $timezone): string
    {
        if ($timezone === null) {
            return self::DEFAULT_TIMEZONE;
        }

        $timezone = trim($timezone);

        if ($timezone === '' || ! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL), true)) {
            return self::DEFAULT_TIMEZONE;
        }

        return $timezone;
    }

    public function forUser(?User $user): string
    {
        return $this->normalize($user?->timezone);
    }

    /**
     * Apply the user timezone to Laravel and PHP for this request.
     */
    public function apply(?User $user): void
    {
        $timezone = $this->forUser($user);

        config()->set('app.timezone', $timezone);
        date_default_timezone_set($timezone);
    }

    /**
     * Store the choice and record the old value in the audit log.
     */
    public function save(User $user, ?string $timezone): string
    {
        $previous = $this->forUser($user);
        $normalized = $this->normalize($timezone);

        $user->update(['timezone' => $normalized]);
        AuditService::logUpdate($user, [
            'timezone' => $previous,
        ], 'User timezone updated');

        return $normalized;
    }
}
