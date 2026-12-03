<?php

namespace App\Services;

use App\Mail\DeliveryTestMail;
use App\Models\Site;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

class EmailDeliveryTestService
{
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

        Mail::to($recipient)->send(new DeliveryTestMail($site->domain));
    }
}
