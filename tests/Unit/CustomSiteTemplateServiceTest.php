<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\CustomSiteTemplateService;
use InvalidArgumentException;
use Tests\TestCase;

class CustomSiteTemplateServiceTest extends TestCase
{
    public function test_it_saves_only_known_settings_for_one_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $template = app(CustomSiteTemplateService::class)->save($user->id, 'My Laravel', [
            'php' => '8.4',
            'basepath' => '/public',
            'unknown' => 'ignored',
        ]);

        $this->assertSame(['php' => '8.4', 'basepath' => '/public'], $template->settings);
        $this->assertDatabaseHas('custom_site_templates', [
            'id' => $template->id,
            'user_id' => $user->id,
            'name' => 'My Laravel',
        ]);
        $this->assertSame(0, app(CustomSiteTemplateService::class)->forUser($other->id)->count());
    }

    public function test_it_exposes_saved_templates_in_the_form_shape(): void
    {
        $user = User::factory()->create();
        $service = app(CustomSiteTemplateService::class);
        $saved = $service->save($user->id, 'Lean', ['php' => '8.3', 'basepath' => '/']);

        $options = $service->options($user->id);
        $key = 'custom:'.$saved->id;

        $this->assertArrayHasKey($key, $options);
        $this->assertSame('My template: Lean', $options[$key]['name']);
        $this->assertSame(['php' => '8.3', 'basepath' => '/'], $options[$key]['settings']);
    }

    public function test_it_rejects_a_bad_name(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        app(CustomSiteTemplateService::class)->save($user->id, 'bad|name', ['php' => '8.4']);
    }

    public function test_it_rejects_a_duplicate_name_for_the_same_user(): void
    {
        $user = User::factory()->create();
        $service = app(CustomSiteTemplateService::class);
        $service->save($user->id, 'Same', ['php' => '8.4']);

        $this->expectException(InvalidArgumentException::class);

        $service->save($user->id, ' Same ', ['php' => '8.3']);
    }

    public function test_it_rejects_invalid_settings_and_empty_templates(): void
    {
        $user = User::factory()->create();
        $service = app(CustomSiteTemplateService::class);

        try {
            $service->save($user->id, 'Bad PHP', ['php' => '9.9']);
            $this->fail('Invalid PHP version should be rejected.');
        } catch (InvalidArgumentException) {
            // Expected.
        }

        $this->expectException(InvalidArgumentException::class);

        $service->save($user->id, 'Empty', ['unknown' => 'value']);
    }

    public function test_it_only_deletes_templates_of_the_given_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $service = app(CustomSiteTemplateService::class);
        $mine = $service->save($user->id, 'Mine', ['php' => '8.4']);
        $theirs = $service->save($other->id, 'Theirs', ['php' => '8.3']);

        $this->assertTrue($service->delete($user->id, $mine->id));
        $this->assertFalse($service->delete($user->id, $theirs->id));
        $this->assertDatabaseMissing('custom_site_templates', ['id' => $mine->id]);
        $this->assertDatabaseHas('custom_site_templates', ['id' => $theirs->id]);
    }
}
