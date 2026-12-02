<?php

namespace Tests\Feature;

use App\Models\SetupToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetupTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_mark_as_used_invalidates_token(): void
    {
        $token = SetupToken::create([
            'token' => 'setup-token',
            'used' => false,
            'expires_at' => now()->addDay(),
        ]);

        $this->assertTrue($token->isValid());

        $token->markAsUsed();

        $this->assertFalse($token->fresh()->isValid());
    }
}
