<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\SetType;
use App\Models\User;

class SetTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ManageLotteries->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageLotteries->value);
    }

    public function update(User $user, SetType $setType): bool
    {
        return $user->can(Permission::ManageLotteries->value);
    }
}
