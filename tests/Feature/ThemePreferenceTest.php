<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserThemeService;
use Tests\TestCase;

class ThemePreferenceTest extends TestCase
{
    public function test_saves_theme_preference(): void
    {
        $user = User::factory()->create();

        $service = app(UserThemeService::class);
        $normalized = $service->save($user, 'dark');

        $this->assertSame('dark', $normalized);
        $this->assertSame('dark', $user->fresh()->theme);
    }

    public function test_normalizes_invalid_theme(): void
    {
        $service = app(UserThemeService::class);

        $this->assertSame(UserThemeService::DEFAULT_THEME, $service->normalize('nope'));
    }
}
