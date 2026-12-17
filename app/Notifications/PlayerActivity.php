<?php

namespace App\Notifications;

use App\Models\Battle;
use App\Models\User;
use Illuminate\Notifications\Notification;

class PlayerActivity extends Notification
{
    public function __construct(
        private string $title,
        private string $message,
        private ?string $url,
        private ?array $target = null,
    ) {}

    public static function challenge(User $challenger, Battle $battle, bool $activated): self
    {
        $message = "@{$challenger->username} challenged you to a guitar battle.";
        if ($activated) {
            $message .= ' Your GUIT4R membership is now active.';
        }

        return new self('Battle challenge', $message, route('battles.show', $battle, absolute: false));
    }

    public function via(): array
    {
        return ['database'];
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
