<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Lottery;
use App\Models\User;

class LotteryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ManageLotteries->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ManageLotteries->value);
    }

    public function update(User $user, Lottery $lottery): bool
    {
        return $user->can(Permission::ManageLotteries->value);
    }

    /** Lotteries with draws are deactivated, never deleted. */
    public function delete(User $user, Lottery $lottery): bool
    {
        return $user->can(Permission::ManageLotteries->value) && ! $lottery->draws()->exists();
    }
}
