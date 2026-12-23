<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpCompatibilityTest extends TestCase
{
    public function test_compatibility_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/compatibility')
            ->assertOk()
            ->assertSee('Compatibility checks')
            ->assertSee('module:doctor');
    }
}
