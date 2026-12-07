<?php

namespace App\Services;

use App\Mail\DeliveryTestMail;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use RuntimeException;

class EmailDeliveryTestService
{
    public function __construct(private EmailRateLimitService $rateLimits) {}

    /**
     * Send a test message through the configured mail transport.
     *
     * @throws InvalidArgumentException
     */
    public function send(Site $site, string $recipient): void
    {
        $recipient = trim($recipient);

        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please enter a valid email address.');
        }

        $sender = (string) (config('mail.from.address') ?: 'no-reply@'.$site->domain);
        $decision = $this->rateLimits->registerSend($site, $sender);

        if (! $decision['allowed']) {
            throw new RuntimeException('The outbound rate limit is reached.');
        }

        Mail::to($recipient)->send(new DeliveryTestMail($site->domain));
    }
}
