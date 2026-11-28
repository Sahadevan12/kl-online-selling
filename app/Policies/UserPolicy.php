<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ManageUsers->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::ManageUsers->value);
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can(Permission::ManageUsers->value);
    }

    /**
     * Changing role or deactivating: never on your own account, so the shop
     * can't lock itself out of owner access.
     */
    public function changeAccess(User $actor, User $target): bool
    {
        return $actor->can(Permission::ManageUsers->value) && ! $actor->is($target);
    }
}
