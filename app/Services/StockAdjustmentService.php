<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Draw;
use App\Models\StockBatch;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Owner corrections to stock: damaged / missing tickets and removing
 * tickets that were entered by mistake (only if never sold).
 */
class StockAdjustmentService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  list<int>  $ticketIds
     */
    public function markDamaged(Draw $draw, array $ticketIds, string $reason, User $by): int
    {
        return $this->inLockedDraw($draw, function (Draw $draw) use ($ticketIds, $reason, $by) {
            $tickets = $this->lockTickets($draw, $ticketIds, [TicketStatus::Available]);

            Ticket::query()->whereIn('id', $tickets->modelKeys())->update([
                'status' => TicketStatus::Damaged->value,
                'note' => mb_substr($reason, 0, 191),
                'updated_at' => now(),
            ]);

            $this->logger->log('stock.damaged', $draw, ['count' => $tickets->count(), 'reason' => $reason, 'tickets' => $tickets->map->label()->take(50)->all()], $by);

            return $tickets->count();
        });
    }

    /**
     * Put damaged tickets back into available stock (e.g. found again).
     *
     * @param  list<int>  $ticketIds
     */
    public function restore(Draw $draw, array $ticketIds, User $by): int
    {
        return $this->inLockedDraw($draw, function (Draw $draw) use ($ticketIds, $by) {
            $tickets = $this->lockTickets($draw, $ticketIds, [TicketStatus::Damaged]);

            Ticket::query()->whereIn('id', $tickets->modelKeys())->update([
                'status' => TicketStatus::Available->value,
                'note' => null,
                'updated_at' => now(),
            ]);

            $this->logger->log('stock.restored', $draw, ['count' => $tickets->count(), 'tickets' => $tickets->map->label()->take(50)->all()], $by);

            return $tickets->count();
        });
    }

    /**
     * Delete tickets entered by mistake. Only available or damaged tickets
     * that were never part of a sale can be removed.
     *
     * @param  list<int>  $ticketIds
     */
    public function remove(Draw $draw, array $ticketIds, User $by): int
    {
        return $this->inLockedDraw($draw, function (Draw $draw) use ($ticketIds, $by) {
            $tickets = $this->lockTickets($draw, $ticketIds, [TicketStatus::Available, TicketStatus::Damaged], neverSold: true);

            Ticket::query()->whereIn('id', $tickets->modelKeys())->delete();

            $this->logger->log('stock.removed', $draw, ['count' => $tickets->count(), 'tickets' => $tickets->map->label()->take(50)->all()], $by);

            return $tickets->count();
        });
    }

    /**
     * Undo a stock entry: removes the batch's tickets that are still
     * available/damaged and never sold. Sold or held tickets stay.
     */
    public function undoBatch(StockBatch $batch, User $by): int
    {
        $ids = $batch->tickets()->pluck('id')->all();

        $removed = $this->remove($batch->draw, $ids, $by);

        $batch->update(['meta' => array_merge($batch->meta ?? [], ['undone_at' => now()->toDateTimeString(), 'undone_count' => $removed])]);

        return $removed;
    }

    /**
     * @template T
     *
     * @param  callable(Draw): T  $callback
     * @return T
     */
    private function inLockedDraw(Draw $draw, callable $callback): mixed
    {
        return DB::transaction(function () use ($draw, $callback) {
            $locked = Draw::query()->whereKey($draw->id)->lockForUpdate()->firstOrFail();

            if ($locked->isFinal()) {
                throw new BusinessRuleException("Draw {$locked->draw_number} is {$locked->status->label()}; its stock can no longer be changed.");
            }

            return $callback($locked);
        });
    }

    /**
     * @param  list<int>  $ids
     * @param  list<TicketStatus>  $allowed
     * @return \Illuminate\Database\Eloquent\Collection<int, Ticket>
     */
    private function lockTickets(Draw $draw, array $ids, array $allowed, bool $neverSold = false)
    {
        if ($ids === []) {
            throw new BusinessRuleException('Select at least one ticket.');
        }

        $query = Ticket::query()
            ->where('draw_id', $draw->id)
            ->whereIn('id', $ids)
            ->status(...$allowed)
            ->orderBy('id')
            ->lockForUpdate();

        if ($neverSold) {
            $query->neverSold();
        }

        $tickets = $query->get(['id', 'series', 'number']);

        if ($tickets->isEmpty()) {
            $names = implode(' or ', array_map(fn (TicketStatus $s) => strtolower($s->label()), $allowed));
            throw new BusinessRuleException("None of the selected tickets can be changed. Only {$names} tickets qualify.");
        }

        return $tickets;
    }
}
