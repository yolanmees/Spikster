<?php

namespace Tests\Feature;

use App\Models\ModuleReview;
use App\Models\User;
use Tests\TestCase;

class ModuleReviewTest extends TestCase
{
    public function test_creates_review(): void
    {
        $user = User::factory()->create();

        $review = ModuleReview::create([
            'module_name' => 'demo-module',
            'user_id' => $user->id,
            'rating' => 5,
            'review' => 'Great module.',
        ]);

        $this->assertDatabaseHas('module_reviews', [
            'module_name' => 'demo-module',
            'user_id' => $user->id,
            'rating' => 5,
        ]);
    }
}
