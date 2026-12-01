<?php

use App\Services\ReservationService;
use App\Services\TicketHoldService;
use App\Services\TicketPhotoService;
use App\Services\UnsoldService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Run the scheduler with `php artisan schedule:work` (dev) or a cron entry
| `* * * * * php artisan schedule:run` (server).
*/

Artisan::command('luckydesk:close-due-draws', function (UnsoldService $unsold) {
    $closed = $unsold->closeDueDraws();

    if ($closed === []) {
        $this->info('No draws due for closing.');

        return;
    }

    foreach ($closed as $drawNumber => $count) {
        $this->info("Closed {$drawNumber}: {$count} ticket(s) marked unsold.");
    }
})->purpose('Close draws past their sale close time and mark remaining stock as unsold');

Artisan::command('luckydesk:release-expired-holds', function (TicketHoldService $holds) {
    $released = $holds->releaseExpired();
    $this->info("Released {$released} expired hold(s).");
})->purpose('Return tickets whose sell-screen hold has expired to available stock');

Artisan::command('luckydesk:expire-reservations', function (ReservationService $reservations) {
    $count = $reservations->expireDue();
    $this->info("Expired {$count} reservation(s).");
})->purpose('Expire phone reservations past their time and release their tickets');

Artisan::command('luckydesk:prune-ticket-photos', function (TicketPhotoService $photos) {
    $this->info('Deleted '.$photos->prune().' old ticket photo(s).');
})->purpose('Delete ticket photos a few days after their draw to save disk space');

Schedule::command('luckydesk:prune-ticket-photos')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('luckydesk:release-expired-holds')->everyMinute()->withoutOverlapping();
Schedule::command('luckydesk:expire-reservations')->everyMinute()->withoutOverlapping();
Schedule::command('luckydesk:close-due-draws')->everyMinute()->withoutOverlapping();
