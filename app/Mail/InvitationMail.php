<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class InvitationMail extends Mailable
{
    public function __construct(
        public readonly string $sender,
        public readonly string $link,
        public readonly bool $challenge,
        public readonly bool $activated = false,
    ) {}

    public function build(): self
    {
        $subject = match (true) {
            $this->challenge => 'A GUIT4R battle challenge',
            $this->activated => 'Your GUIT4R membership is active',
            default => 'You’re invited to GUIT4R',
        };

        return $this->subject($subject)
            ->view('mail.invitation')
            ->text('mail.invitation-text');
    }
}
