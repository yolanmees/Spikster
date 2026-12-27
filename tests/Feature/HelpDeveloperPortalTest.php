<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpDeveloperPortalTest extends TestCase
{
    public function test_developer_portal_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/developer-portal')
            ->assertOk()
            ->assertSee('Developer portal')
            ->assertSee('module:validate-manifest');
    }
}
