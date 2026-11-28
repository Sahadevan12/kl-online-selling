<?php

namespace App\Services;

use App\Enums\DrawStatus;
use App\Enums\TicketStatus;
use App\Enums\ReservationStatus;
use App\Models\Draw;
use App\Models\Reservation;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Closing a draw: every ticket still available (or held but not paid for)
 * becomes UNSOLD and the draw is set to closed.
 *
 * Runs automatically every minute for draws past sale_close_at
 * (luckydesk:close-due-draws), and manually from the Draws screen.
 */
class UnsoldService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @return int number of tickets marked unsold
     */
    public function closeDraw(Draw $draw, ?User $by = null, string $trigger = 'manual'): int
    {
        return DB::transaction(function () use ($draw, $by, $trigger) {
            $locked = Draw::query()->whereKey($draw->id)->lockForUpdate()->firstOrFail();

            if ($locked->isFinal()) {
                return 0;
            }

            $unsold = Ticket::query()
                ->where('draw_id', $locked->id)
                ->status(TicketStatus::Available, TicketStatus::Held)
                ->whereNull('sale_id')
                ->update([
                    'status' => TicketStatus::Unsold->value,
                    'updated_at' => now(),
                ] + Ticket::CLEARED_HOLD);

            // Reservations for this draw can no longer be collected.
            Reservation::query()->active()->where('draw_id', $locked->id)
                ->update(['status' => ReservationStatus::Expired->value, 'updated_at' => now()]);

            $locked->update([
                'status' => DrawStatus::Closed,
                'closed_at' => now(),
            ]);

            $this->logger->log('draw.closed', $locked, [
                'trigger' => $trigger,
                'unsold' => $unsold,
                'sale_close_at' => $locked->sale_close_at->toDateTimeString(),
            ], $by);

            $draw->setRawAttributes($locked->getAttributes(), true);

            return $unsold;
        });
    }

    /**
     * Close every open draw whose sale_close_at has passed.
     *
     * @return array<string, int> draw_number => tickets marked unsold
     */
    public function closeDueDraws(): array
    {
        $closed = [];

        Draw::query()->dueForClosing()->orderBy('sale_close_at')->each(function (Draw $draw) use (&$closed) {
            $closed[$draw->draw_number] = $this->closeDraw($draw, null, 'scheduler');
        });

        return $closed;
    }
}
