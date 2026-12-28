<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpCenterTest extends TestCase
{
    public function test_help_center_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help')
            ->assertOk()
            ->assertSee('Help center')
            ->assertSee('Compatibility checks')
            ->assertSee('Frequently asked questions');
    }
}
