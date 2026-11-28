<?php

namespace App\Enums;

/**
 * Every permission name used by policies, gates and the `can:` middleware.
 * Synced to the database by RolesAndPermissionsSeeder.
 */
enum Permission: string
{
    case ManageUsers = 'users.manage';
    case ManageSettings = 'settings.manage';
    case ManageLotteries = 'lotteries.manage';
    case ManageStock = 'stock.manage';
    case ViewStock = 'stock.view';
    case SellTickets = 'sales.create';
    case ViewOwnSales = 'sales.view-own';
    case ViewAllSales = 'sales.view-all';
    case CancelSales = 'sales.cancel';
    case ManageReservations = 'reservations.manage';
    case ViewReports = 'reports.view';
    case ViewActivityLog = 'activity.view';
    case ManageResults = 'results.manage';

    public function label(): string
    {
        return match ($this) {
            self::ManageUsers => 'Manage staff accounts',
            self::ManageSettings => 'Edit shop settings',
            self::ManageLotteries => 'Manage lotteries, draws and set types',
            self::ManageStock => 'Add / remove / damage stock',
            self::ViewStock => 'View stock',
            self::SellTickets => 'Sell tickets at the counter',
            self::ViewOwnSales => 'View own sales and receipts',
            self::ViewAllSales => 'View all sales',
            self::CancelSales => 'Cancel sales',
            self::ManageReservations => 'Create and convert phone reservations',
            self::ViewReports => 'View dashboards and reports',
            self::ViewActivityLog => 'View activity log',
            self::ManageResults => 'Enter draw results',
        };
    }
}
