<?php

namespace Tests\Unit;

use App\Mail\DeliveryTestMail;
use App\Models\Site;
use App\Services\EmailDeliveryTestService;
use App\Services\EmailRateLimitService;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class EmailDeliveryTestServiceTest extends TestCase
{
    public function test_sends_test_mail_to_the_recipient(): void
    {
        Mail::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);

        app(EmailDeliveryTestService::class)->send($site, '  owner@example.com  ');

        Mail::assertSent(DeliveryTestMail::class, function (DeliveryTestMail $mail) {
            return $mail->hasTo('owner@example.com') && $mail->domain === 'example.test';
        });
    }

    public function test_rejects_an_invalid_recipient_without_sending(): void
    {
        Mail::fake();
        $site = Site::factory()->create();

        try {
            app(EmailDeliveryTestService::class)->send($site, 'not-an-email');
            $this->fail('An invalid recipient should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('valid email address', $exception->getMessage());
        }

        Mail::assertNothingSent();
    }

    public function test_a_blocked_sender_does_not_receive_test_mail(): void
    {
        Mail::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);
        $limits = $this->createMock(EmailRateLimitService::class);
        $limits->expects($this->once())->method('registerSend')
            ->willReturn(['allowed' => false, 'message' => 'The outbound rate limit is reached.']);
        $this->app->instance(EmailRateLimitService::class, $limits);

        try {
            app(EmailDeliveryTestService::class)->send($site, 'owner@example.com');
            $this->fail('A blocked sender should not receive mail.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('rate limit', $exception->getMessage());
        }

        Mail::assertNothingSent();
    }
}
