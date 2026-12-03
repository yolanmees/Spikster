<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\UserLocaleService;
use Tests\TestCase;

class UserLocaleServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        config()->set('app.locale', 'en');
        app()->setLocale('en');

        parent::tearDown();
    }

    public function test_normalize_accepts_supported_locales(): void
    {
        $service = new UserLocaleService;

        $this->assertSame('en', $service->normalize('en'));
        $this->assertSame('nl', $service->normalize('nl'));
    }

    public function test_normalize_rejects_missing_and_unsupported_locales(): void
    {
        $service = new UserLocaleService;

        $this->assertSame('en', $service->normalize(null));
        $this->assertSame('en', $service->normalize(''));
        $this->assertSame('en', $service->normalize('  '));
        $this->assertSame('en', $service->normalize('de'));
        $this->assertSame('en', $service->normalize('nl; DROP TABLE users'));
    }

    public function test_options_lists_panel_languages(): void
    {
        $options = (new UserLocaleService)->options();

        $this->assertSame(['en' => 'English', 'nl' => 'Nederlands'], $options);
    }

    public function test_for_user_falls_back_to_english(): void
    {
        $service = new UserLocaleService;

        $this->assertSame('en', $service->forUser(null));
        $this->assertSame('en', $service->forUser(User::factory()->create()));
        $this->assertSame('nl', $service->forUser(User::factory()->create(['locale' => 'nl'])));
    }

    public function test_apply_sets_laravel_locale(): void
    {
        (new UserLocaleService)->apply(User::factory()->create(['locale' => 'nl']));

        $this->assertSame('nl', config('app.locale'));
        $this->assertSame('nl', app()->getLocale());
        $this->assertSame('Taal', __('preferences.language'));
    }

    public function test_apply_falls_back_for_guests(): void
    {
        (new UserLocaleService)->apply(null);

        $this->assertSame('en', app()->getLocale());
    }

    public function test_save_persists_locale_and_logs_old_value(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $result = (new UserLocaleService)->save($user, 'nl');

        $this->assertSame('nl', $result);
        $this->assertSame('nl', $user->fresh()->locale);
        $this->assertDatabaseHas('audit_logs', [
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'event_type' => 'update',
            'description' => 'User language updated',
        ]);
    }

    public function test_save_rejects_unsupported_locale(): void
    {
        $user = User::factory()->create(['locale' => 'nl']);

        $result = (new UserLocaleService)->save($user, 'de');

        $this->assertSame('en', $result);
        $this->assertSame('en', $user->fresh()->locale);
    }
}
