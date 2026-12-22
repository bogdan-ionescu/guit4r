<?php

namespace App\Services;

use App\Mail\BattleUploadMail;
use App\Models\Battle;
use App\Models\User;
use App\Notifications\PlayerActivity;

class BattleUploadNotifications
{
    public function __construct(private NotificationEmailDelivery $emails) {}

    public function takePublished(Battle $battle, User $uploader, int $turn): void
    {
        $round = $battle->turnDetails($turn)['round'];
        $next = $turn === 4 ? 'Voting is now open.' : 'It’s your turn to upload.';
        $this->send($battle, $uploader, 'New battle take', "@{$uploader->username} published their Round {$round} take. {$next}", 'battle_takes');
    }

    public function audioShared(Battle $battle, User $uploader, string $title): void
    {
        $this->send($battle, $uploader, 'New shared audio', "@{$uploader->username} shared “{$title}” in your battle.", 'shared_audio');
    }

    public function backingTrackAttached(Battle $battle, User $uploader, string $title): void
    {
        $this->send($battle, $uploader, 'New backing track', "@{$uploader->username} added “{$title}” as a backing track in your battle.", 'backing_tracks');
    }

    private function send(Battle $battle, User $uploader, string $heading, string $message, string $preferenceKey): void
    {
        $recipient = $uploader->id === $battle->challenger_id ? $battle->challenged : $battle->challenger;
        if ($recipient->trashed()) {
            return;
        }

        $activity = new PlayerActivity($heading, $message, route('battles.show', $battle, absolute: false), preferenceKey: $preferenceKey);
        $recipient->notify($activity);
        $this->emails->send($recipient, $activity, new BattleUploadMail($heading, $message, $battle->shareUrl()));
    }
}
