<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Reservation;
use App\Models\User;

/**
 * Reservations are shared across the counter: whoever is at the counter
 * when the customer arrives can take the payment.
 */
class ReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ManageReservations->value);
    }

    public function convert(User $user, Reservation $reservation): bool
    {
        return $user->can(Permission::ManageReservations->value)
            && $user->can(Permission::SellTickets->value)
            && $reservation->isActive();
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        return $user->can(Permission::ManageReservations->value) && $reservation->isActive();
    }
}
