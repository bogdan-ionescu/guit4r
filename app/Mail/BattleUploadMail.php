<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class BattleUploadMail extends Mailable
{
    public function __construct(
        public readonly string $heading,
        public readonly string $bodyCopy,
        public readonly string $link,
    ) {}

    public function build(): self
    {
        return $this->subject($this->heading.' · GUIT4R')
            ->view('mail.battle-upload')
            ->text('mail.battle-upload-text');
    }
}
