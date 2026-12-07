<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function manage(User $user, User $guitarist): bool
    {
        return $user->is($guitarist);
    }
}
