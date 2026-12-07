<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Settings\TimezonePreferences;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class TimezonePreferencesTest extends TestCase
{
    public function test_component_shows_saved_timezone(): void
    {
        $user = User::factory()->create(['timezone' => 'Europe/Berlin']);

        $this->actingAs($user);

        Livewire::test(TimezonePreferences::class)
            ->assertSet('timezone', 'Europe/Berlin')
            ->assertSee('Europe/Berlin');
    }

    public function test_save_updates_the_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(TimezonePreferences::class)
            ->set('timezone', 'America/New_York')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('timezone', 'America/New_York');

        $this->assertSame('America/New_York', $user->fresh()->timezone);
    }

    public function test_save_rejects_unknown_timezone(): void
    {
        $user = User::factory()->create(['timezone' => 'UTC']);

        $this->actingAs($user);

        Livewire::test(TimezonePreferences::class)
            ->set('timezone', 'Mars/Olympus')
            ->call('save')
            ->assertHasErrors('timezone');

        $this->assertSame('UTC', $user->fresh()->timezone);
    }
}
