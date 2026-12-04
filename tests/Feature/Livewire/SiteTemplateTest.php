<?php

namespace Tests\Feature\Livewire;

use App\Jobs\CreateSiteJob;
use App\Livewire\Site\NewSite;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SiteTemplateTest extends TestCase
{
    public function test_template_fills_the_visible_fields(): void
    {
        $server = Server::factory()->default()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(NewSite::class)
            ->assertSet('template', '')
            ->call('applyTemplate', 'laravel')
            ->assertSet('template', 'laravel')
            ->assertSet('php', '8.4')
            ->assertSet('basepath', '/public');
    }

    public function test_unknown_template_is_ignored(): void
    {
        Server::factory()->default()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(NewSite::class)
            ->call('applyTemplate', 'missing')
            ->assertSet('template', '')
            ->assertSet('php', '8.3')
            ->assertSet('basepath', '/public');
    }

    public function test_submitting_with_template_queues_template_settings(): void
    {
        Queue::fake();
        $server = Server::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(NewSite::class)
            ->set('domain', 'example.com')
            ->set('serverId', (string) $server->id)
            ->call('applyTemplate', 'laravel')
            ->set('php', '8.3')
            ->call('submit')
            ->assertHasNoErrors();

        Queue::assertPushed(CreateSiteJob::class, function (CreateSiteJob $job) {
            return $job->data['php'] === '8.3'
                && $job->data['basepath'] === '/public'
                && $job->data['php_memory_limit'] === '512M'
                && $job->data['php_max_execution_time'] === '120'
                && $job->data['nginx_upload_limit'] === '64M'
                && $job->data['request_timeout'] === '120';
        });
    }

    public function test_submitting_without_template_keeps_custom_settings(): void
    {
        Queue::fake();
        $server = Server::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(NewSite::class)
            ->set('domain', 'example.com')
            ->set('serverId', (string) $server->id)
            ->set('basepath', '/custom')
            ->call('submit')
            ->assertHasNoErrors();

        Queue::assertPushed(CreateSiteJob::class, function (CreateSiteJob $job) {
            return $job->data['basepath'] === '/custom'
                && ! array_key_exists('php_memory_limit', $job->data)
                && ! array_key_exists('request_timeout', $job->data);
        });
    }
}
