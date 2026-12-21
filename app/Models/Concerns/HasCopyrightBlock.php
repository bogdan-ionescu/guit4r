<?php

namespace App\Models\Concerns;

trait HasCopyrightBlock
{
    public function isCopyrightBlocked(): bool
    {
        return $this->copyright_blocked_at !== null;
    }
}
