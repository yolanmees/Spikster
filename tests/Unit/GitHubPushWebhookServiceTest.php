<?php

namespace Tests\Unit;

use App\Services\GitHubPushWebhookService;
use Tests\TestCase;

class GitHubPushWebhookServiceTest extends TestCase
{
    public function test_normalizes_https_and_ssh_repository_urls(): void
    {
        $service = new GitHubPushWebhookService;

        $this->assertSame(
            'github.com/user/repo',
            $service->normalizeRepository('https://github.com/user/repo.git')
        );
        $this->assertSame(
            'github.com/user/repo',
            $service->normalizeRepository('git@github.com:user/repo.git')
        );
        $this->assertSame(
            'github.com/user/repo',
            $service->normalizeRepository('ssh://git@github.com/user/repo.git')
        );
        $this->assertSame('', $service->normalizeRepository('not a url'));
    }

    public function test_matches_repository_from_full_name_or_clone_url(): void
    {
        $service = new GitHubPushWebhookService;
        $repository = 'https://github.com/user/repo.git';

        $this->assertTrue($service->matchesRepository(['full_name' => 'user/repo'], $repository));
        $this->assertTrue($service->matchesRepository(['clone_url' => 'https://github.com/user/repo.git'], $repository));
        $this->assertFalse($service->matchesRepository(['full_name' => 'user/other'], $repository));
        $this->assertFalse($service->matchesRepository([], $repository));
    }
}
