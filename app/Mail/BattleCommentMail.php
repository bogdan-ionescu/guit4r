<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class BattleCommentMail extends Mailable
{
    public function __construct(
        public readonly string $sender,
        public readonly string $link,
    ) {}

    public function build(): self
    {
        return $this->subject('New battle comment · GUIT4R')
            ->view('mail.battle-update')
            ->text('mail.battle-update-text')
            ->with([
                'heading' => 'New battle comment',
                'bodyCopy' => "@{$this->sender} commented on your battle.",
            ]);
    }
}
