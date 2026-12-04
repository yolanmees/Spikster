<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Site\CertificateVerification;
use App\Models\Site;
use App\Services\CertificateVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CertificateVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_a_valid_certificate(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(CertificateVerificationService::class);
        $service->method('verify')->willReturn([
            'checked' => true,
            'hostname_match' => true,
            'chain_valid' => true,
            'valid_to' => '2027-01-01 00:00:00',
            'errors' => [],
        ]);
        $this->app->instance(CertificateVerificationService::class, $service);

        Livewire::test(CertificateVerification::class, ['site' => $site])
            ->assertSee('Hostname OK')
            ->assertSee('Chain trusted')
            ->assertSee('Valid until 2027-01-01 00:00:00')
            ->assertSee('Certificate covers this site and the chain is trusted.');
    }

    public function test_shows_verification_errors(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(CertificateVerificationService::class);
        $service->method('verify')->willReturn([
            'checked' => true,
            'hostname_match' => false,
            'chain_valid' => false,
            'valid_to' => null,
            'errors' => ['Certificate does not cover this site.', 'Certificate chain is not trusted.'],
        ]);
        $this->app->instance(CertificateVerificationService::class, $service);

        Livewire::test(CertificateVerification::class, ['site' => $site])
            ->assertSee('Hostname mismatch')
            ->assertSee('Chain not trusted')
            ->assertSee('Certificate does not cover this site.')
            ->assertSee('Certificate chain is not trusted.');
    }

    public function test_shows_a_message_when_no_certificate_is_found(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(CertificateVerificationService::class);
        $service->method('verify')->willReturn([
            'checked' => false,
            'hostname_match' => false,
            'chain_valid' => false,
            'valid_to' => null,
            'errors' => ['No certificate found for this site.'],
        ]);
        $this->app->instance(CertificateVerificationService::class, $service);

        Livewire::test(CertificateVerification::class, ['site' => $site])
            ->assertSee('No certificate found for this site.')
            ->assertDontSee('Hostname OK');
    }

    public function test_verify_again_reloads_the_result(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(CertificateVerificationService::class);
        $service->expects($this->exactly(2))
            ->method('verify')
            ->willReturn([
                'checked' => true,
                'hostname_match' => true,
                'chain_valid' => true,
                'valid_to' => null,
                'errors' => [],
            ]);
        $this->app->instance(CertificateVerificationService::class, $service);

        Livewire::test(CertificateVerification::class, ['site' => $site])
            ->call('check')
            ->assertSet('result.hostname_match', true);
    }

    public function test_a_service_error_shows_a_message(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(CertificateVerificationService::class);
        $service->method('verify')->willThrowException(new \RuntimeException('socket gone'));
        $this->app->instance(CertificateVerificationService::class, $service);

        Livewire::test(CertificateVerification::class, ['site' => $site])
            ->assertSee('Could not check the certificate. Try again later.')
            ->assertSet('busy', false);
    }
}
