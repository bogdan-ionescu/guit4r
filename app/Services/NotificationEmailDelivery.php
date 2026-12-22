<?php

namespace App\Services;

use App\Mail\NotificationPreferenceAwareMail;
use App\Mail\PlayerActivityMail;
use App\Models\User;
use App\Notifications\PlayerActivity;
use Illuminate\Mail\Mailable;

class NotificationEmailDelivery
{
    public function __construct(
        private NotificationPreferences $preferences,
        private MailDelivery $mail,
    ) {}

    public function send(User $recipient, PlayerActivity $activity, ?Mailable $message = null): bool
    {
        if (! $this->preferences->enabled($recipient, $activity->preferenceKey(), 'email')) {
            return false;
        }

        $message ??= new PlayerActivityMail($activity->title(), $activity->message(), $activity->url() ?? route('home', absolute: false));
        if ($message instanceof NotificationPreferenceAwareMail) {
            $settingsUrl = $recipient->username
                ? route('guitarists.manage', ['guitarist' => $recipient->username, 'section' => 'notifications'])
                : route('home');
            $message->withNotificationSettingsUrl($settingsUrl);
        }

        return $this->mail->send($recipient->email, $message);
    }
}
