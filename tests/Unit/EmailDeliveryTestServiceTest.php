<?php

namespace Tests\Unit;

use App\Mail\DeliveryTestMail;
use App\Models\Site;
use App\Services\EmailDeliveryTestService;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

class EmailDeliveryTestServiceTest extends TestCase
{
    public function test_sends_test_mail_to_the_recipient(): void
    {
        Mail::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);

        (new EmailDeliveryTestService)->send($site, '  owner@example.com  ');

        Mail::assertSent(DeliveryTestMail::class, function (DeliveryTestMail $mail) {
            return $mail->hasTo('owner@example.com') && $mail->domain === 'example.test';
        });
    }

    public function test_rejects_an_invalid_recipient_without_sending(): void
    {
        Mail::fake();
        $site = Site::factory()->create();

        try {
            (new EmailDeliveryTestService)->send($site, 'not-an-email');
            $this->fail('An invalid recipient should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('valid email address', $exception->getMessage());
        }

        Mail::assertNothingSent();
    }
}
