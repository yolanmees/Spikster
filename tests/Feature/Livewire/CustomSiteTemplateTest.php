<?php

namespace Tests\Feature\Livewire;

use App\Jobs\CreateSiteJob;
use App\Livewire\Site\NewSite;
use App\Models\Server;
use App\Models\User;
use App\Services\CustomSiteTemplateService;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class CustomSiteTemplateTest extends TestCase
{
    public function test_a_saved_template_fills_the_form(): void
    {
        Server::factory()->default()->create();
        $user = User::factory()->create();
        $saved = app(CustomSiteTemplateService::class)->save($user->id, 'My Laravel', [
            'php' => '8.4',
            'basepath' => '/public',
        ]);
        $this->actingAs($user);

        Livewire::test(NewSite::class)
            ->call('applyTemplate', 'custom:'.$saved->id)
            ->assertSet('template', 'custom:'.$saved->id)
            ->assertSet('php', '8.4')
            ->assertSet('basepath', '/public');
    }

    public function test_a_user_can_save_and_apply_a_template_from_the_form(): void
    {
        Server::factory()->default()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(NewSite::class)
            ->set('php', '8.2')
            ->set('basepath', '/custom')
            ->set('templateName', 'My site')
            ->call('saveTemplate')
            ->assertHasNoErrors()
            ->assertSet('templateName', '');

        $saved = app(CustomSiteTemplateService::class)->forUser($user->id)->first();
        $this->assertNotNull($saved);
        $this->assertSame(['php' => '8.2', 'basepath' => '/custom'], $saved->settings);

        Livewire::test(NewSite::class)
            ->call('applyTemplate', 'custom:'.$saved->id)
            ->assertSet('php', '8.2')
            ->assertSet('basepath', '/custom');
    }

    public function test_a_saved_template_is_used_when_creating_a_site(): void
    {
        Queue::fake();
        $server = Server::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(NewSite::class)
            ->set('php', '8.2')
            ->set('basepath', '/custom')
            ->set('templateName', 'My site')
            ->call('saveTemplate')
            ->assertHasNoErrors()
            ->set('domain', 'example.com')
            ->set('serverId', (string) $server->id)
            ->call('submit')
            ->assertHasNoErrors();

        Queue::assertPushed(CreateSiteJob::class, fn (CreateSiteJob $job) => $job->data['php'] === '8.2'
            && $job->data['basepath'] === '/custom');
    }

    public function test_a_user_can_delete_their_own_template(): void
    {
        Server::factory()->default()->create();
        $user = User::factory()->create();
        $saved = app(CustomSiteTemplateService::class)->save($user->id, 'Old', ['php' => '8.3']);
        $this->actingAs($user);

        Livewire::test(NewSite::class)
            ->call('deleteTemplate', $saved->id)
            ->assertSet('customTemplates', []);

        $this->assertDatabaseMissing('custom_site_templates', ['id' => $saved->id]);
    }

    public function test_a_user_cannot_delete_a_template_of_another_user(): void
    {
        Server::factory()->default()->create();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $saved = app(CustomSiteTemplateService::class)->save($other->id, 'Not mine', ['php' => '8.3']);
        $this->actingAs($user);

        Livewire::test(NewSite::class)
            ->call('deleteTemplate', $saved->id)
            ->assertSet('customTemplates', []);

        $this->assertDatabaseHas('custom_site_templates', ['id' => $saved->id]);
    }
}
