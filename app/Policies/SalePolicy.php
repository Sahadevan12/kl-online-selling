<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ViewAllSales->value) || $user->can(Permission::ViewOwnSales->value);
    }

    /** Employees only see their own sales; the owner sees all. */
    public function view(User $user, Sale $sale): bool
    {
        return $user->can(Permission::ViewAllSales->value)
            || ($user->can(Permission::ViewOwnSales->value) && $sale->sold_by === $user->id);
    }

    public function cancel(User $user, Sale $sale): bool
    {
        if (! $user->can(Permission::CancelSales->value) || $sale->isCancelled()) {
            return false;
        }

        $draw = $sale->draw;

        return ! $draw->isFinal() && $draw->sale_close_at->isFuture();
    }
}
