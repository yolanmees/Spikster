<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpReviewsTest extends TestCase
{
    public function test_reviews_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/reviews')
            ->assertOk()
            ->assertSee('Reviews and ratings')
            ->assertSee('module:doctor');
    }
}
