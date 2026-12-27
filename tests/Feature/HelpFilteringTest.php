<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpFilteringTest extends TestCase
{
    public function test_filtering_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/filtering')
            ->assertOk()
            ->assertSee('Available filters')
            ->assertSee('Saved filters');
    }
}
