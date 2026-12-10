<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class BattleChallengeMail extends Mailable
{
    public function __construct(
        public readonly string $sender,
        public readonly string $link,
        public readonly bool $activated = false,
    ) {}

    public function build(): self
    {
        return $this->subject('A GUIT4R battle challenge')
            ->view('mail.invitation')
            ->text('mail.invitation-text')
            ->with(['challenge' => true, 'existingMember' => true]);
    }
}
