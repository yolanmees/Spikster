<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\UserTimezoneService;
use Tests\TestCase;

class UserTimezoneServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');
        config()->set('app.timezone', 'UTC');

        parent::tearDown();
    }

    public function test_normalize_accepts_valid_timezone(): void
    {
        $service = new UserTimezoneService;

        $this->assertSame('Europe/Amsterdam', $service->normalize('Europe/Amsterdam'));
    }

    public function test_normalize_rejects_missing_and_invalid_timezone(): void
    {
        $service = new UserTimezoneService;

        $this->assertSame('UTC', $service->normalize(null));
        $this->assertSame('UTC', $service->normalize(''));
        $this->assertSame('UTC', $service->normalize('  '));
        $this->assertSame('UTC', $service->normalize('Mars/Olympus'));
        $this->assertSame('UTC', $service->normalize('UTC; DROP TABLE users'));
    }

    public function test_options_contains_common_timezones(): void
    {
        $options = (new UserTimezoneService)->options();

        $this->assertArrayHasKey('UTC', $options);
        $this->assertArrayHasKey('Europe/Amsterdam', $options);
        $this->assertSame('Europe/Amsterdam', $options['Europe/Amsterdam']);
    }

    public function test_for_user_falls_back_to_utc(): void
    {
        $service = new UserTimezoneService;

        $this->assertSame('UTC', $service->forUser(null));
        $this->assertSame('UTC', $service->forUser(User::factory()->create()));
        $this->assertSame('Asia/Tokyo', $service->forUser(User::factory()->create(['timezone' => 'Asia/Tokyo'])));
    }

    public function test_apply_sets_laravel_and_php_timezone(): void
    {
        $user = User::factory()->create(['timezone' => 'America/New_York']);

        (new UserTimezoneService)->apply($user);

        $this->assertSame('America/New_York', config('app.timezone'));
        $this->assertSame('America/New_York', date_default_timezone_get());
    }

    public function test_save_persists_timezone_and_logs_old_value(): void
    {
        $user = User::factory()->create(['timezone' => 'UTC']);

        $result = (new UserTimezoneService)->save($user, 'Europe/Berlin');

        $this->assertSame('Europe/Berlin', $result);
        $this->assertSame('Europe/Berlin', $user->fresh()->timezone);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'event_type' => 'update',
            'description' => 'User timezone updated',
        ]);
    }

    public function test_save_rejects_invalid_timezone(): void
    {
        $user = User::factory()->create(['timezone' => 'Europe/Berlin']);

        $result = (new UserTimezoneService)->save($user, 'Invalid/Zone');

        $this->assertSame('UTC', $result);
        $this->assertSame('UTC', $user->fresh()->timezone);
    }
}
