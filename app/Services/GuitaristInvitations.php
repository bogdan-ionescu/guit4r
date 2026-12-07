<?php

namespace App\Services;

use App\Mail\InvitationMail;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class GuitaristInvitations
{
    public function issue(User $sender, string $email, bool $challenge = false): array
    {
        $token = Str::random(64);
        $invitation = $sender->sentInvitations()->create([
            'email' => $email,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'challenge' => $challenge,
        ]);
        $link = $invitation->signupUrl();

        return [
            'invitation_url' => $link,
            'mail_sent' => $this->deliver($email, new InvitationMail($sender->username, $link, $challenge)),
        ];
    }

    public function deliver(string $email, Mailable $message): bool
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
