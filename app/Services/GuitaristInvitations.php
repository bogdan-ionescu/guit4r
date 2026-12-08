<?php

namespace App\Services;

use App\Mail\InvitationMail;
use App\Models\User;
use Illuminate\Support\Str;

class GuitaristInvitations
{
    public function __construct(private MailDelivery $mail) {}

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
            'mail_sent' => $this->mail->send($email, new InvitationMail($sender->username, $link, $challenge)),
        ];
    }
}
