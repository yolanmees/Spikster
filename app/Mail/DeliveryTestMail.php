<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class DeliveryTestMail extends Mailable
{
    public function __construct(public string $domain) {}

    public function build(): self
    {
        return $this->subject('Spikster mail delivery test for '.$this->domain)
            ->text('emails.delivery-test-text');
    }
}
