<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpShortcutsTest extends TestCase
{
    public function test_shortcuts_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/shortcuts')
            ->assertOk()
            ->assertSee('App store shortcuts')
            ->assertSee('module:doctor');
    }
}
