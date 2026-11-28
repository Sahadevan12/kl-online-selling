<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Sidebar menu. An item shows only when its route exists and the user holds
 * its permission, so links for later phases appear once their routes are added.
 */
class Navigation
{
    /**
     * @return list<array{label: string, items: list<array{label: string, route: string, icon: string, active: string}>}>
     */
    public static function groups(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $groups = [
            'Counter' => [
                ['Dashboard', 'dashboard', 'home', null, 'dashboard'],
                ['Sell tickets', 'sell.index', 'ticket', Permission::SellTickets, 'sell.*'],
                ['Reservations', 'reservations.index', 'phone', Permission::ManageReservations, 'reservations.*'],
                ['Customer requests', 'requests.index', 'clipboard', Permission::ManageReservations, 'requests.*'],
                ['My sales', 'sales.mine', 'receipt', Permission::ViewOwnSales, 'sales.mine'],
            ],
            'Stock' => [
                ['Stock', 'stock.index', 'archive', Permission::ViewStock, 'stock.*'],
                ['Draws', 'draws.index', 'calendar', Permission::ManageLotteries, 'draws.*'],
                ['Lotteries', 'lotteries.index', 'sparkles', Permission::ManageLotteries, 'lotteries.*'],
                ['Set types', 'set-types.index', 'squares', Permission::ManageLotteries, 'set-types.*'],
            ],
            'Reports' => [
                ['All sales', 'sales.index', 'banknotes', Permission::ViewAllSales, 'sales.index'],
                ['Unsold stock', 'reports.unsold', 'chart-bar', Permission::ViewReports, 'reports.unsold'],
                ['Staff performance', 'reports.performance', 'trending-up', Permission::ViewReports, 'reports.performance'],
            ],
            'Admin' => [
                ['Staff accounts', 'users.index', 'users', Permission::ManageUsers, 'users.*'],
                ['Activity log', 'activity.index', 'clipboard', Permission::ViewActivityLog, 'activity.*'],
                ['Settings', 'settings.edit', 'cog', Permission::ManageSettings, 'settings.*'],
            ],
        ];

        $result = [];

        foreach ($groups as $label => $items) {
            $visible = [];

            foreach ($items as [$itemLabel, $route, $icon, $permission, $active]) {
                if (! Route::has($route)) {
                    continue;
                }

                if ($permission && ! $user->can($permission->value)) {
                    continue;
                }

                $visible[] = ['label' => $itemLabel, 'route' => $route, 'icon' => $icon, 'active' => $active];
            }

            if ($visible) {
                $result[] = ['label' => $label, 'items' => $visible];
            }
        }

        return $result;
    }
}
