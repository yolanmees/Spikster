<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpSecurityTest extends TestCase
{
    public function test_security_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/security')
            ->assertOk()
            ->assertSee('Application security')
            ->assertSee('module:doctor');
    }
}
