<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpInstallTest extends TestCase
{
    public function test_install_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/install')
            ->assertOk()
            ->assertSee('Install an app')
            ->assertSee('module:validate-manifest');
    }
}
