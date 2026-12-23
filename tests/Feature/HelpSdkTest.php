<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpSdkTest extends TestCase
{
    public function test_sdk_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/sdk')
            ->assertOk()
            ->assertSee('SDK and developer tools')
            ->assertSee('module:validate-manifest');
    }
}
