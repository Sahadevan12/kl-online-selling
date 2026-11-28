<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ViewStock->value);
    }

    /** Mark damaged / restore / remove. Draw-level checks live in DrawPolicy::manageStock. */
    public function manage(User $user): bool
    {
        return $user->can(Permission::ManageStock->value);
    }
}
