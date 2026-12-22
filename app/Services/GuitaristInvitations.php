<?php

namespace App\Services;

use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\PlayerActivity;
use Illuminate\Support\Str;

class GuitaristInvitations
{
    public function __construct(private MailDelivery $mail, private NotificationEmailDelivery $emails) {}

    public function issue(User $sender, string $email, bool $challenge = false): array
    {
        $invitation = $this->create($sender, $email, $challenge);
        $link = $invitation->signupUrl();

        return [
            'invitation_url' => $link,
            'mail_sent' => $this->mail->send($email, new InvitationMail($sender->username, $link, $challenge)),
        ];
    }

    /** The caller must lock the recipient inside a transaction. */
    public function activate(User $sender, User $recipient, bool $challenge = false): bool
    {
        if (! $recipient->membership_pending) {
            return false;
        }

        $invitation = $this->create($sender, Str::lower($recipient->email), $challenge);
        $invitation->recipient()->associate($recipient);
        $invitation->redeemed_at = now();
        $invitation->saveOrFail();
        $recipient->membership_pending = false;
        $recipient->saveOrFail();

        if (! $challenge) {
            $notification = new PlayerActivity(
                'Your membership is active',
                "@{$sender->username} invited you to GUIT4R. You can now challenge guitarists and vote on battles.",
                route('guitarists.show', $recipient->username, absolute: false),
                preferenceKey: 'account_updates',
            );
            $recipient->notify($notification);
            $this->emails->send($recipient, $notification);
        }

        return true;
    }

    public function sendActivation(User $sender, User $recipient): bool
    {
        $profile = rtrim(config('app.url'), '/').route('guitarists.show', $recipient->username, absolute: false);

        return $this->mail->send($recipient->email, new InvitationMail($sender->username, $profile, false, activated: true));
    }

    private function create(User $sender, string $email, bool $challenge): Invitation
    {
        $token = Str::random(64);

        return $sender->sentInvitations()->create([
            'email' => $email,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'challenge' => $challenge,
        ]);
    }
}
