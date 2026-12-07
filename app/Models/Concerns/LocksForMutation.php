<?php

namespace App\Models\Concerns;

use Illuminate\Database\Query\Expression;

trait LocksForMutation
{
    /** Call inside a transaction before reading the mutable state. */
    public static function lockForMutation(int $id): static
    {
        $query = static::whereKey($id);

        if ($query->getModel()->getConnection()->getDriverName() === 'sqlite') {
            // SQLite ignores FOR UPDATE, so acquire its write lock before reading.
            $query->toBase()->update(['updated_at' => new Expression('updated_at')]);
        }

        return $query->lockForUpdate()->firstOrFail();
    }
}
