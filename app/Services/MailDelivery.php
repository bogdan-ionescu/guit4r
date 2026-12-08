<?php

namespace App\Services;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MailDelivery
{
    public function send(string $email, Mailable $message): bool
    {
        try {
            Mail::to($email)->send($message);

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
