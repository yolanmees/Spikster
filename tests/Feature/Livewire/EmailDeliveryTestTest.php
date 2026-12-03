<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Email\EmailDeliveryTest;
use App\Mail\DeliveryTestMail;
use App\Models\Site;
use App\Models\User;
use App\Services\EmailDeliveryTestService;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class EmailDeliveryTestTest extends TestCase
{
    public function test_send_test_email_sends_the_message(): void
    {
        Mail::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);
        $user = User::factory()->create(['email' => 'admin@example.test']);
        $this->actingAs($user);

        Livewire::test(EmailDeliveryTest::class, ['site' => $site])
            ->assertSet('recipient', 'admin@example.test')
            ->set('recipient', 'owner@example.com')
            ->call('sendTestEmail')
            ->assertSet('message', 'Test email sent.')
            ->assertSet('error', false)
            ->assertSee('Test email sent.');

        Mail::assertSent(DeliveryTestMail::class, fn (DeliveryTestMail $mail) => $mail->hasTo('owner@example.com'));
    }

    public function test_send_test_email_validates_the_recipient(): void
    {
        Mail::fake();
        $site = Site::factory()->create();

        Livewire::test(EmailDeliveryTest::class, ['site' => $site])
            ->set('recipient', 'bad-address')
            ->call('sendTestEmail')
            ->assertHasErrors('recipient');

        Mail::assertNothingSent();
    }

    public function test_send_test_email_hides_transport_errors(): void
    {
        $site = Site::factory()->create();
        $service = $this->createMock(EmailDeliveryTestService::class);
        $service->method('send')->willThrowException(new RuntimeException('secret transport details'));
        $this->app->instance(EmailDeliveryTestService::class, $service);

        Livewire::test(EmailDeliveryTest::class, ['site' => $site])
            ->set('recipient', 'owner@example.com')
            ->call('sendTestEmail')
            ->assertSet('error', true)
            ->assertSee('Check your mail settings.')
            ->assertDontSee('secret transport details')
            ->assertSet('isSending', false);
    }
}
