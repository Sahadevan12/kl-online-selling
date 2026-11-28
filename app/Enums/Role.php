<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Employee = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Employee => 'Counter staff',
        };
    }

    /**
     * Permissions granted to the role. The owner gets everything.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Employee => [
                Permission::ViewStock,
                Permission::SellTickets,
                Permission::ViewOwnSales,
                Permission::ManageReservations,
            ],
        };
    }
}
