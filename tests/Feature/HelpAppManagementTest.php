<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpAppManagementTest extends TestCase
{
    public function test_app_management_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/app-management')
            ->assertOk()
            ->assertSee('Installed app management')
            ->assertSee('module:doctor');
    }
}
