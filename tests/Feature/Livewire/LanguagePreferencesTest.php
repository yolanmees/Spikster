<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Settings\LanguagePreferences;
use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class LanguagePreferencesTest extends TestCase
{
    protected function tearDown(): void
    {
        config()->set('app.locale', 'en');
        app()->setLocale('en');

        parent::tearDown();
    }

    public function test_component_shows_saved_language(): void
    {
        $user = User::factory()->create(['locale' => 'nl']);

        $this->actingAs($user);

        Livewire::test(LanguagePreferences::class)
            ->assertSet('locale', 'nl')
            ->assertSee('Nederlands');
    }

    public function test_save_updates_the_user_and_applies_the_language(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Livewire::test(LanguagePreferences::class)
            ->set('locale', 'nl')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('locale', 'nl')
            ->assertSee('Taal opgeslagen.');

        $this->assertSame('nl', $user->fresh()->locale);
        $this->assertSame('nl', app()->getLocale());
    }

    public function test_save_rejects_unknown_language(): void
    {
        $user = User::factory()->create(['locale' => 'nl']);

        $this->actingAs($user);

        Livewire::test(LanguagePreferences::class)
            ->set('locale', 'de')
            ->call('save')
            ->assertHasErrors('locale');

        $this->assertSame('nl', $user->fresh()->locale);
    }
}
