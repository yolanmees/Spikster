<?php

namespace Tests\Feature;

use App\Http\Middleware\SetUserLocale;
use App\Livewire\Settings\LanguagePreferences;
use App\Livewire\Settings\TimezonePreferences;
use App\Models\User;
use App\Services\UserLocaleService;
use Illuminate\Http\Request;
use Tests\TestCase;

class UserLocaleTest extends TestCase
{
    protected function tearDown(): void
    {
        config()->set('app.locale', 'en');
        app()->setLocale('en');

        parent::tearDown();
    }

    public function test_middleware_applies_saved_locale(): void
    {
        $user = User::factory()->create(['locale' => 'nl']);
        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => $user);

        $response = (new SetUserLocale(new UserLocaleService))->handle($request, function (Request $request) {
            $this->assertSame('nl', config('app.locale'));
            $this->assertSame('nl', app()->getLocale());

            return response('ok');
        });

        $this->assertSame('ok', $response->getContent());
    }

    public function test_middleware_keeps_default_for_guests(): void
    {
        $request = Request::create('/dashboard');

        $response = (new SetUserLocale(new UserLocaleService))->handle($request, function (Request $request) {
            $this->assertSame('en', app()->getLocale());

            return response('ok');
        });

        $this->assertSame('ok', $response->getContent());
    }

    public function test_preferences_section_shows_language_component(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('settings.section', ['section' => 'preferences']))
            ->assertOk()
            ->assertSeeLivewire(TimezonePreferences::class)
            ->assertSeeLivewire(LanguagePreferences::class);
    }
}
