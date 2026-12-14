<?php

namespace App\Services;

use App\Mail\BattleUploadMail;
use App\Models\Battle;
use App\Models\User;
use App\Notifications\PlayerActivity;

class BattleUploadNotifications
{
    public function __construct(private MailDelivery $mail) {}

    public function takePublished(Battle $battle, User $uploader, int $turn): void
    {
        $round = $battle->turnDetails($turn)['round'];
        $next = $turn === 4 ? 'Voting is now open.' : 'It’s your turn to upload.';
        $this->send($battle, $uploader, 'New battle take', "@{$uploader->username} published their Round {$round} take. {$next}");
    }

    public function audioShared(Battle $battle, User $uploader, string $title): void
    {
        $this->send($battle, $uploader, 'New shared audio', "@{$uploader->username} shared “{$title}” in your battle.");
    }

    private function send(Battle $battle, User $uploader, string $heading, string $message): void
    {
        $recipient = $uploader->id === $battle->challenger_id ? $battle->challenged : $battle->challenger;
        if ($recipient->trashed()) {
            return;
        }

        $recipient->notify(new PlayerActivity($heading, $message, route('battles.show', $battle, absolute: false)));
        $this->mail->send($recipient->email, new BattleUploadMail($heading, $message, $battle->shareUrl()));
    }
}
