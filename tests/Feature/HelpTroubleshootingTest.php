<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpTroubleshootingTest extends TestCase
{
    public function test_troubleshooting_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/troubleshooting')
            ->assertOk()
            ->assertSee('Package does not install')
            ->assertSee('module:validate-manifest');
    }
}
