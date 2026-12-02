<?php

namespace Tests\Unit;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrustedDeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_is_expired(): void
    {
        $this->assertTrue((new TrustedDevice(['expires_at' => now()->subMinute()]))->isExpired());
        $this->assertFalse((new TrustedDevice(['expires_at' => now()->addMinute()]))->isExpired());
    }

    public function test_touch_refreshes_timestamps_and_returns_true(): void
    {
        $user = User::factory()->create();
        $device = TrustedDevice::create([
            'user_id' => $user->id,
            'device_token' => TrustedDevice::generateToken(),
            'ip_address' => '127.0.0.1',
            'last_used_at' => now()->subDays(40),
            'expires_at' => now()->subDay(),
        ]);

        $this->assertTrue($device->touch());
        $this->assertTrue($device->last_used_at->greaterThan(now()->subMinute()));
        $this->assertTrue($device->expires_at->greaterThan(now()->addDays(29)));
    }
}
