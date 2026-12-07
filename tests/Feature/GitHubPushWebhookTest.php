<?php

namespace Tests\Feature;

use App\Jobs\PublishReleaseOnPush;
use App\Models\Site;
use App\Models\SitePushWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GitHubPushWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    private SitePushWebhook $config;

    private string $secret = 'a-test-secret-for-github';

    protected function setUp(): void
    {
        parent::setUp();

        $this->site = Site::factory()->withRepository()->create();
        $this->config = SitePushWebhook::create([
            'site_id' => $this->site->site_id,
            'secret' => $this->secret,
            'branch' => 'main',
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'ref' => 'refs/heads/main',
            'after' => str_repeat('a', 40),
            'repository' => [
                'full_name' => 'user/repo',
                'clone_url' => 'https://github.com/user/repo.git',
                'ssh_url' => 'git@github.com:user/repo.git',
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function push(array $payload, ?string $secret = null): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, $secret ?? $this->secret);

        return $this->call('POST', "/api/webhooks/github/push/{$this->site->site_id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body);
    }

    public function test_valid_push_queues_a_release(): void
    {
        Queue::fake();

        $this->push($this->payload())
            ->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('queued', true);

        Queue::assertPushed(PublishReleaseOnPush::class, fn (PublishReleaseOnPush $job): bool => $job->siteId === $this->site->site_id
            && $job->branch === 'main'
            && $job->commitHash === str_repeat('a', 40));

        $this->assertDatabaseHas('site_push_webhooks', [
            'site_id' => $this->site->site_id,
            'last_commit' => str_repeat('a', 40),
        ]);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        Queue::fake();

        $this->push($this->payload(), 'wrong-secret')->assertStatus(401);

        Queue::assertNothingPushed();
    }

    public function test_push_for_another_branch_is_ignored(): void
    {
        Queue::fake();

        $this->push($this->payload(['ref' => 'refs/heads/develop']))
            ->assertOk()
            ->assertJsonPath('queued', false);

        Queue::assertNothingPushed();
    }

    public function test_push_from_another_repository_is_ignored(): void
    {
        Queue::fake();

        $this->push($this->payload(['repository' => ['full_name' => 'other/repo']]))
            ->assertOk()
            ->assertJsonPath('queued', false);

        Queue::assertNothingPushed();
    }

    public function test_same_commit_is_not_queued_twice(): void
    {
        Queue::fake();

        $this->push($this->payload())->assertStatus(202);
        $this->push($this->payload())->assertOk()->assertJsonPath('queued', false);

        Queue::assertPushed(PublishReleaseOnPush::class, 1);
    }

    public function test_inactive_webhook_is_ignored(): void
    {
        Queue::fake();
        $this->config->update(['is_active' => false]);

        $this->push($this->payload())->assertOk()->assertJsonPath('queued', false);

        Queue::assertNothingPushed();
    }

    public function test_unknown_site_returns_not_found(): void
    {
        Queue::fake();

        $body = json_encode($this->payload(), JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, $this->secret);

        $this->call('POST', '/api/webhooks/github/push/ste_unknown', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body)->assertNotFound();

        Queue::assertNothingPushed();
    }
}
