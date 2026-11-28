<?php

namespace App\Policies;

use App\Enums\DrawStatus;
use App\Enums\Permission;
use App\Models\Draw;
use App\Models\User;

class DrawPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ManageLotteries->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageLotteries->value);
    }

    public function update(User $user, Draw $draw): bool
    {
        return $user->can(Permission::ManageLotteries->value) && ! $draw->isFinal();
    }

    public function open(User $user, Draw $draw): bool
    {
        return $user->can(Permission::ManageLotteries->value) && $draw->status === DrawStatus::Draft;
    }

    public function close(User $user, Draw $draw): bool
    {
        return $user->can(Permission::ManageLotteries->value) && ! $draw->isFinal();
    }

    public function delete(User $user, Draw $draw): bool
    {
        return $user->can(Permission::ManageLotteries->value) && ! $draw->isFinal();
    }

    /** Stock entry and corrections. */
    public function manageStock(User $user, Draw $draw): bool
    {
        return $user->can(Permission::ManageStock->value) && $draw->acceptsStock();
    }

    public function viewStock(User $user, Draw $draw): bool
    {
        return $user->can(Permission::ViewStock->value);
    }
}
