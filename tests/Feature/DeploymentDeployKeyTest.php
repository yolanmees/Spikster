<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\SiteDeployKey;
use App\Services\DeployKeyService;
use App\Services\DeploymentService;
use App\Services\RemoteDaemonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploymentDeployKeyTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_KEY = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJO7V9hMdkC1IitmoZpbRcf4wKgCk75isJmqaxGXBSFk spikster:test';

    public function test_deploy_tells_the_daemon_to_use_the_site_key(): void
    {
        $site = Site::factory()->withRepository('git@github.com:user/repo.git')->create();
        SiteDeployKey::create([
            'site_id' => $site->site_id,
            'public_key' => self::PUBLIC_KEY,
            'fingerprint' => DeployKeyService::fingerprint(self::PUBLIC_KEY),
        ]);

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('deploySite')->with(
            $this->anything(),
            $this->callback(fn (array $params): bool => ($params['deploy_key'] ?? null) === 'true')
        )->willReturn(['success' => true, 'output' => 'deployed']);

        (new DeploymentService($daemon))->deploySite($site);
    }

    public function test_deploy_without_a_key_keeps_the_flag_off(): void
    {
        $site = Site::factory()->withRepository()->create();

        $daemon = $this->createMock(RemoteDaemonService::class);
        $daemon->expects($this->once())->method('deploySite')->with(
            $this->anything(),
            $this->callback(fn (array $params): bool => ($params['deploy_key'] ?? null) === 'false')
        )->willReturn(['success' => true, 'output' => 'deployed']);

        (new DeploymentService($daemon))->deploySite($site);
    }
}
