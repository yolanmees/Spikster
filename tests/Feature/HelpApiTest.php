<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpApiTest extends TestCase
{
    public function test_api_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/api')
            ->assertOk()
            ->assertSee('Public app store API')
            ->assertSee('module:doctor');
    }
}
