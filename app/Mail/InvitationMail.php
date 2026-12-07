<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class InvitationMail extends Mailable
{
    public function __construct(
        public readonly string $sender,
        public readonly string $link,
        public readonly bool $challenge,
    ) {}

    public function build(): self
    {
        return $this->subject($this->challenge ? 'A GUIT4R battle challenge' : 'You’re invited to GUIT4R')
            ->view('mail.invitation')
            ->text('mail.invitation-text');
    }
}
