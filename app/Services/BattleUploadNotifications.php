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

    public function takeReplacementRequested(Battle $battle, User $requester, int $turn): void
    {
        $recipient = $requester->id === $battle->challenger_id ? $battle->challenged : $battle->challenger;
        $round = $battle->turnDetails($turn)['round'];
        $activity = new PlayerActivity(
            'Take replacement requested',
            "@{$requester->username} asked to replace their Round {$round} take. Review it in your battle.",
            route('battles.show', $battle, absolute: false),
            preferenceKey: 'battle_take_replacements',
        );
        $recipient->notify($activity);
        $this->emails->send($recipient, $activity);
    }

    public function takeReplacementResolved(Battle $battle, User $requester, int $turn, bool $approved): void
    {
        $round = $battle->turnDetails($turn)['round'];
        $title = $approved ? 'Take replacement approved' : 'Take replacement declined';
        $message = $approved
            ? "Your opponent approved your Round {$round} take replacement. The battle now uses your new take."
            : "Your opponent declined your Round {$round} take replacement. Your original take remains in the battle.";
        $activity = new PlayerActivity(
            $title,
            $message,
            route('battles.show', $battle, absolute: false),
            preferenceKey: 'battle_take_replacements',
        );
        $requester->notify($activity);
        $this->emails->send($requester, $activity);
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
