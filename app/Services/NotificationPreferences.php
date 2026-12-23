<?php

namespace App\Services;

use App\Models\User;

class NotificationPreferences
{
    private const TYPES = [
        'battle_challenges' => ['Battle challenges', true],
        'battle_comments' => ['Battle comments', true],
        'battle_takes' => ['Battle takes', true],
        'battle_take_replacements' => ['Battle take replacement requests', true],
        'shared_audio' => ['Shared audio in battles', true],
        'backing_tracks' => ['Backing tracks added to battles', true],
        'new_followers' => ['New followers', false],
        'profile_recordings' => ['New profile recordings', false],
        'recording_likes' => ['Recording likes', false],
        'comment_likes' => ['Comment likes', false],
        'followed_activity' => ['Activity from followed guitarists', false],
        'account_updates' => ['Account and membership updates', false],
    ];

    /** @return array<string, array{label: string, in_app: bool, email: bool}> */
    public function forUser(User $user): array
    {
        $saved = $user->notification_preferences ?? [];
        $preferences = [];
        foreach (self::TYPES as $key => [$label, $emailDefault]) {
            $preferences[$key] = [
                'label' => $label,
                'in_app' => (bool) data_get($saved, "{$key}.in_app", true),
                'email' => (bool) data_get($saved, "{$key}.email", $emailDefault),
            ];
        }

        return $preferences;
    }

    public function enabled(User $user, string $type, string $channel): bool
    {
        $preferences = $this->forUser($user);

        return isset($preferences[$type][$channel]) && $preferences[$type][$channel] === true;
    }

    /** @param array<string, array{in_app: bool, email: bool}> $values */
    public function save(User $user, array $values): void
    {
        $preferences = [];
        foreach (self::TYPES as $key => [, $emailDefault]) {
            $preferences[$key] = [
                'in_app' => (bool) $values[$key]['in_app'],
                'email' => (bool) $values[$key]['email'],
            ];
        }

        $user->notification_preferences = $preferences;
        $user->save();
    }
}
