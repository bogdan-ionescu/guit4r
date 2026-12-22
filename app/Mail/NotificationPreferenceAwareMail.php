<?php

namespace App\Mail;

interface NotificationPreferenceAwareMail
{
    public function withNotificationSettingsUrl(string $url): static;
}
