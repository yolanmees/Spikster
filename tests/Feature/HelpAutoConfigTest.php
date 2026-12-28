<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpAutoConfigTest extends TestCase
{
    public function test_auto_config_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/auto-config')
            ->assertOk()
            ->assertSee('Automatic configuration')
            ->assertSee('module:doctor');
    }
}
