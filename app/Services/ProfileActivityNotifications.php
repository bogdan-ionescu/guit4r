<?php

namespace App\Services;

use App\Models\Battle;
use App\Models\Recording;
use App\Models\User;
use App\Notifications\PlayerActivity;

class ProfileActivityNotifications
{
    public function __construct(private NotificationEmailDelivery $emails) {}

    public function recordingPublished(User $guitarist, Recording $recording): void
    {
        $this->notifyFollowers(
            $guitarist,
            new PlayerActivity(
                'New profile recording',
                "@{$guitarist->username} published a new recording: “{$recording->title}”.",
                route('guitarists.show', $guitarist->username, absolute: false).'#recordings-title',
                preferenceKey: 'profile_recordings',
            ),
        );
    }

    public function challengedSomeone(User $guitarist, User $opponent, Battle $battle): void
    {
        $this->notifyFollowers(
            $guitarist,
            new PlayerActivity(
                'Battle challenge sent',
                "@{$guitarist->username} challenged @{$opponent->username} to a battle.",
                route('battles.show', $battle, absolute: false),
                preferenceKey: 'followed_activity',
            ),
        );
    }

    public function joinedBattle(User $guitarist, User $opponent, Battle $battle): void
    {
        $this->notifyFollowers(
            $guitarist,
            new PlayerActivity(
                'Joined a battle',
                "@{$guitarist->username} joined a battle with @{$opponent->username}.",
                route('battles.show', $battle, absolute: false),
                preferenceKey: 'followed_activity',
            ),
        );
    }

    public function publishedBattleTake(User $guitarist, Battle $battle, int $turn): void
    {
        $round = $battle->turnDetails($turn)['round'];

        $this->notifyFollowers(
            $guitarist,
            new PlayerActivity(
                'New battle take',
                "@{$guitarist->username} published their Round {$round} take.",
                route('battles.show', $battle, absolute: false),
                preferenceKey: 'followed_activity',
            ),
        );
    }

    public function attachedBackingTrack(User $guitarist, Battle $battle, string $title, int $otherPlayerId): void
    {
        $this->notifyFollowers(
            $guitarist,
            new PlayerActivity(
                'Backing track added to a battle',
                "@{$guitarist->username} added “{$title}” as a backing track in their battle.",
                route('battles.show', $battle, absolute: false),
                preferenceKey: 'followed_activity',
            ),
            [$otherPlayerId],
        );
    }

    public function battleVotingStarted(Battle $battle): void
    {
        $challenger = $battle->challenger;
        $challenged = $battle->challenged;
        $participants = [$battle->challenger_id, $battle->challenged_id];
        $notification = new PlayerActivity(
            'Voting is open',
            "Voting is open for @{$challenger->username} and @{$challenged->username}’s battle.",
            route('battles.show', $battle, absolute: false),
            preferenceKey: 'followed_activity',
        );

        User::query()
            ->whereNotNull('username')
            ->whereNotIn('id', $participants)
            ->whereIn('id', fn ($query) => $query->select('follower_id')
                ->from('guitarist_follows')
                ->whereIn('followed_id', $participants))
            ->chunkById(100, function ($followers) use ($notification) {
                foreach ($followers as $follower) {
                    $follower->notify($notification);
                    $this->emails->send($follower, $notification);
                }
            });
    }

    private function notifyFollowers(User $guitarist, PlayerActivity $notification, array $excludeIds = []): void
    {
        $guitarist->followers()
            ->whereNotNull('users.username')
            ->whereNotIn('users.id', $excludeIds)
            ->chunkById(100, function ($followers) use ($notification) {
                foreach ($followers as $follower) {
                    $follower->notify($notification);
                    $this->emails->send($follower, $notification);
                }
            }, 'users.id');
    }
}
