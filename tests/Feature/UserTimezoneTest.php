<?php

namespace Tests\Feature;

use App\Http\Middleware\SetUserTimezone;
use App\Livewire\Settings\TimezonePreferences;
use App\Models\User;
use App\Services\UserTimezoneService;
use Illuminate\Http\Request;
use Tests\TestCase;

class UserTimezoneTest extends TestCase
{
    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');
        config()->set('app.timezone', 'UTC');

        parent::tearDown();
    }

    public function test_middleware_applies_saved_timezone(): void
    {
        $user = User::factory()->create(['timezone' => 'Asia/Tokyo']);
        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => $user);

        $response = (new SetUserTimezone(new UserTimezoneService))->handle($request, function (Request $request) {
            $this->assertSame('Asia/Tokyo', config('app.timezone'));
            $this->assertSame('Asia/Tokyo', date_default_timezone_get());

            return response('ok');
        });

        $this->assertSame('ok', $response->getContent());
    }

    public function test_middleware_keeps_default_for_guests(): void
    {
        $request = Request::create('/dashboard');

        $response = (new SetUserTimezone(new UserTimezoneService))->handle($request, function (Request $request) {
            $this->assertSame('UTC', config('app.timezone'));

            return response('ok');
        });

        $this->assertSame('ok', $response->getContent());
    }

    public function test_preferences_section_needs_login(): void
    {
        $this->get(route('settings.section', ['section' => 'preferences']))
            ->assertRedirect('/login');
    }

    public function test_preferences_section_shows_timezone_component(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('settings.section', ['section' => 'preferences']))
            ->assertOk()
            ->assertSeeLivewire(TimezonePreferences::class);
    }
}
