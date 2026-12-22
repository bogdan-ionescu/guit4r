<?php

namespace App\Notifications;

use App\Models\Battle;
use App\Models\User;
use App\Services\NotificationPreferences;
use Illuminate\Notifications\Notification;

class PlayerActivity extends Notification
{
    public function __construct(
        private string $title,
        private string $message,
        private ?string $url,
        private ?array $target = null,
        private ?string $preferenceKey = null,
    ) {}

    public static function challenge(User $challenger, Battle $battle, bool $activated): self
    {
        $message = "@{$challenger->username} challenged you to a guitar battle.";
        if ($activated) {
            $message .= ' Your GUIT4R membership is now active.';
        }

        return new self('Battle challenge', $message, route('battles.show', $battle, absolute: false), preferenceKey: 'battle_challenges');
    }

    public function via($notifiable): array
    {
        return app(NotificationPreferences::class)->enabled($notifiable, $this->preferenceKey(), 'in_app')
            ? ['database']
            : [];
    }

    public function preferenceKey(): string
    {
        return $this->preferenceKey ?? 'account_updates';
    }

    public function title(): string
    {
        return $this->title;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function url(): ?string
    {
        return $this->url;
    }

    public function toDatabase(): array
    {
        return array_filter([
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'target' => $this->target,
        ], fn ($value) => $value !== null);
    }
}
