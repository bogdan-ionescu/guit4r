<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class PasswordResetMail extends Mailable
{
    public function __construct(public readonly string $link) {}

    public function build(): self
    {
        return $this->subject('Reset your GUIT4R password')
            ->view('mail.password-reset')
            ->text('mail.password-reset-text');
    }
}
