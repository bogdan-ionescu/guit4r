<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class PlayerActivityMail extends Mailable implements NotificationPreferenceAwareMail
{
    private ?string $notificationSettingsUrl = null;

    public function __construct(
        public readonly string $heading,
        public readonly string $bodyCopy,
        public readonly string $link,
    ) {}

    public function withNotificationSettingsUrl(string $url): static
    {
        $this->notificationSettingsUrl = $url;

        return $this;
    }

    public function build(): self
    {
        return $this->subject($this->heading.' · GUIT4R')
            ->view('mail.activity-update')
            ->text('mail.activity-update-text')
            ->with(['notificationSettingsUrl' => $this->notificationSettingsUrl]);
    }
}
