<?php

namespace Tests\Feature;

use App\Models\SupportTicket;
use App\Models\User;
use Tests\TestCase;

class SupportTicketTest extends TestCase
{
    public function test_creates_ticket(): void
    {
        $user = User::factory()->create();

        $ticket = SupportTicket::create([
            'user_id' => $user->id,
            'subject' => 'Help needed',
            'message' => 'Something broke.',
            'status' => 'open',
        ]);

        $this->assertDatabaseHas('support_tickets', [
            'user_id' => $user->id,
            'subject' => 'Help needed',
            'status' => 'open',
        ]);
    }
}
