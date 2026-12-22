<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ThemeToggleTest extends TestCase
{
    public function test_app_layout_does_not_use_alpine_darkmode_state(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertDontSee('darkMode:', false);
        $response->assertDontSee('x-data="{ sidebarOpen: false, darkMode:', false);
    }

    public function test_app_layout_bootstraps_theme_from_localstorage_with_system_fallback(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString("localStorage.getItem('theme')", $content);
        $this->assertStringContainsString('prefers-color-scheme: dark', $content);
    }

    public function test_toggle_button_writes_theme_to_localstorage(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString("localStorage.setItem('theme'", $content);
    }

    public function test_guest_layout_bootstraps_theme_from_localstorage_with_system_fallback(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString("localStorage.getItem('theme')", $content);
        $this->assertStringContainsString('prefers-color-scheme: dark', $content);
    }

    public function test_toggle_button_cookie_includes_expires_for_persistence(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('expires=', $content);
        $this->assertStringContainsString('max-age=31536000', $content);
    }
}
