<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\WildcardCertificate;
use App\Models\Site;
use App\Models\User;
use App\Services\WildcardCertificateService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WildcardCertificateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    public function test_component_issues_a_wildcard_certificate_for_the_site(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $service = $this->createMock(WildcardCertificateService::class);
        $service->expects($this->once())
            ->method('issue')
            ->with($this->callback(fn (Site $arg) => $arg->getKey() === $site->getKey()), 'example.test')
            ->willReturn(true);
        $this->app->instance(WildcardCertificateService::class, $service);

        Livewire::test(WildcardCertificate::class, ['site' => $site])
            ->assertSet('domain', 'example.test')
            ->call('issue')
            ->assertSee('Wildcard certificate issued');
    }

    public function test_component_shows_an_error_when_issuing_fails(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        $service = $this->createMock(WildcardCertificateService::class);
        $service->method('issue')->willReturn(false);
        $this->app->instance(WildcardCertificateService::class, $service);

        Livewire::test(WildcardCertificate::class, ['site' => $site])
            ->call('issue')
            ->assertSee('Could not issue the wildcard certificate');
    }

    public function test_component_denies_users_without_ssl_permission(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $this->actingAs(User::factory()->create()->assignRole('Customer'));

        $service = $this->createMock(WildcardCertificateService::class);
        $service->expects($this->never())->method('issue');
        $this->app->instance(WildcardCertificateService::class, $service);

        Livewire::test(WildcardCertificate::class, ['site' => $site])
            ->call('issue')
            ->assertForbidden();
    }

    public function test_component_requires_a_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);

        Livewire::test(WildcardCertificate::class, ['site' => $site])
            ->set('domain', '')
            ->call('issue')
            ->assertHasErrors(['domain']);
    }
}
