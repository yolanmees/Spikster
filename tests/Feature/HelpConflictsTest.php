<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpConflictsTest extends TestCase
{
    public function test_conflicts_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/conflicts')
            ->assertOk()
            ->assertSee('Conflict checks')
            ->assertSee('module:check-conflicts');
    }
}
