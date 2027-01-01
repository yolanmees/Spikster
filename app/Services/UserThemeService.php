<?php

namespace App\Services;

use App\Models\User;

class UserThemeService
{
    public const DEFAULT_THEME = 'system';

    public function options(): array
    {
        return [
            'system' => 'System',
            'light' => 'Light',
            'dark' => 'Dark',
        ];
    }

    public function normalize(?string $theme): string
    {
        if ($theme === null) {
            return self::DEFAULT_THEME;
        }

        $theme = trim($theme);

        if (! array_key_exists($theme, $this->options())) {
            return self::DEFAULT_THEME;
        }

        return $theme;
    }

    public function forUser(?User $user): string
    {
        return $this->normalize($user?->theme);
    }

    public function save(User $user, ?string $theme): string
    {
        $normalized = $this->normalize($theme);

        $user->update(['theme' => $normalized]);

        return $normalized;
    }
}
