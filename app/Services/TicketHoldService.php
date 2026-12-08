<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Draw;
use App\Models\Reservation;
use App\Models\SetType;
use App\Models\Ticket;
use App\Models\User;
use App\Support\HoldLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Holding tickets on the sell screen.
 *
 * Every hold runs in a transaction that locks the ticket rows with
 * SELECT … FOR UPDATE, then updates them only where they are still
 * sellable and checks the affected row count. Two staff members can
 * therefore never hold (and so never sell) the same ticket.
 */
class TicketHoldService
{
    /** Stops one counter from tying up a whole draw. */
    public const MAX_HELD_TICKETS = 300;

    public function __construct(private readonly SettingsService $settings) {}

    public function holdMinutes(): int
    {
        return max(1, (int) $this->settings->get('hold_minutes', 10));
    }

    /** Hold one ticket (a "single"). */
    public function holdSingle(User $user, Draw $draw, Ticket $ticket, SetType $setType): HoldLine
    {
        if ($ticket->draw_id !== $draw->id) {
            throw new BusinessRuleException('That ticket belongs to another draw.');
        }

        if (! $setType->isSingle()) {
            throw new BusinessRuleException("{$setType->name} is not a single-ticket type.");
        }

        return $this->holdTickets($user, $draw, $setType, $ticket->number, [$ticket->series]);
    }

    /** Hold a set: the same number in every series the set type covers. */
    public function holdSet(User $user, Draw $draw, SetType $setType, string $number): HoldLine
    {
        $draw->loadMissing('lottery.setSeries');

        if (! $setType->appliesTo($draw->lottery->category)) {
            throw new BusinessRuleException("{$setType->name} can't be used for {$draw->lottery->name}.");
        }

        $series = $setType->seriesFor($draw->lottery);
        if (count($series) < 2) {
            throw new BusinessRuleException("{$setType->name} is not a set for this lottery.");
        }

        return $this->holdTickets($user, $draw, $setType, $number, $series);
    }

    /**
     * @param  list<string>  $series
     */
    private function holdTickets(User $user, Draw $draw, SetType $setType, string $number, array $series): HoldLine
    {
        if (! preg_match('/^\d{6}$/', $number)) {
            throw new BusinessRuleException('Ticket numbers have 6 digits.');
        }

        return DB::transaction(function () use ($user, $draw, $setType, $number, $series) {
            // Shared lock: a draw being closed (which takes FOR UPDATE) waits for us, and vice versa.
            $draw = Draw::query()->with('lottery')->whereKey($draw->id)->sharedLock()->firstOrFail();

            if (! $draw->isSellable()) {
                throw new BusinessRuleException("Sales for {$draw->draw_number} are closed.");
            }

            $elsewhere = Ticket::query()->counterHold()->where('held_by', $user->id)
                ->where('draw_id', '!=', $draw->id)->with('draw:id,draw_number')->first();
            if ($elsewhere) {
                throw new BusinessRuleException("You still have tickets of {$elsewhere->draw->draw_number} selected. Finish or clear that sale first.");
            }

            $alreadyHeld = Ticket::query()->counterHold()->where('held_by', $user->id)->count();
            if ($alreadyHeld + count($series) > self::MAX_HELD_TICKETS) {
                throw new BusinessRuleException('You can hold at most '.self::MAX_HELD_TICKETS.' tickets at once. Complete this sale first.');
            }

            $tickets = Ticket::query()
                ->where('draw_id', $draw->id)
                ->where('number', $number)
                ->whereIn('series', $series)
                ->orderBy('id')
                ->lockForUpdate()
                ->with('holder:id,name')
                ->get();

            $missing = array_values(array_diff($series, $tickets->pluck('series')->all()));
            if ($missing) {
                throw new BusinessRuleException("{$number} is not in stock for series ".implode(', ', $missing).'.');
            }

            foreach ($tickets as $ticket) {
                if (! $ticket->isSellableNow()) {
                    throw new BusinessRuleException($this->unavailableReason($ticket, $user));
                }
            }

            $group = (string) Str::uuid();
            $expiresAt = CarbonImmutable::now()->addMinutes($this->holdMinutes())->startOfSecond();

            $affected = Ticket::query()
                ->whereIn('id', $tickets->modelKeys())
                ->sellable()
                ->update([
                    'status' => TicketStatus::Held->value,
                    'held_by' => $user->id,
                    'hold_expires_at' => $expiresAt,
                    'hold_group' => $group,
                    'hold_set_type_id' => $setType->id,
                    'reservation_id' => null, // an expired reservation's ticket picked again
                    'updated_at' => now(),
                ]);

            if ($affected !== $tickets->count()) {
                // Should be impossible under the row lock; roll back to be safe.
                throw new BusinessRuleException('Someone else just picked one of these tickets. Please try again.');
            }

            $ordered = $tickets->sortBy(fn (Ticket $t) => array_search($t->series, $series, true))->values();

            return new HoldLine(
                group: $group,
                drawId: $draw->id,
                setTypeId: $setType->id,
                setTypeName: $setType->name,
                number: $number,
                series: $ordered->pluck('series')->all(),
                ticketIds: $ordered->modelKeys(),
                unitPrice: (string) $draw->face_price,
                expiresAt: $expiresAt,
            );
        });
    }

    /** Deselect: release one line (single or set) held by this user. */
    public function release(User $user, string $group): int
    {
        return Ticket::query()
            ->where('hold_group', $group)
            ->where('held_by', $user->id)
            ->where('status', TicketStatus::Held->value)
            ->whereNull('sale_id')
            ->whereNull('reservation_id')
            ->update(['status' => TicketStatus::Available->value, 'updated_at' => now()] + Ticket::CLEARED_HOLD);
    }

    /** Clear the whole selection of this user. */
    public function releaseAll(User $user): int
    {
        return Ticket::query()
            ->where('held_by', $user->id)
            ->where('status', TicketStatus::Held->value)
            ->whereNotNull('hold_group')
            ->whereNull('sale_id')
            ->whereNull('reservation_id')
            ->update(['status' => TicketStatus::Available->value, 'updated_at' => now()] + Ticket::CLEARED_HOLD);
    }

    /**
     * Return expired sell-screen holds to stock. Runs every minute from the
     * scheduler and lazily whenever the sell screen renders a draw.
     * Expired reservations are handled by ReservationService::expireDue().
     */
    public function releaseExpired(?Draw $draw = null): int
    {
        return Ticket::query()
            ->where('status', TicketStatus::Held->value)
            ->where('hold_expires_at', '<=', now())
            ->whereNull('sale_id')
            ->whereNull('reservation_id')
            ->when($draw, fn ($q) => $q->where('draw_id', $draw->id))
            ->update(['status' => TicketStatus::Available->value, 'updated_at' => now()] + Ticket::CLEARED_HOLD);
    }

    /**
     * Restart the hold timer on everything this user holds (e.g. when the
     * customer is ready to pay). Only works while the holds are still valid.
     */
    public function extend(User $user): ?CarbonImmutable
    {
        $expiresAt = CarbonImmutable::now()->addMinutes($this->holdMinutes())->startOfSecond();

        $updated = Ticket::query()
            ->counterHold()
            ->where('held_by', $user->id)
            ->whereNotNull('hold_group')
            ->update(['hold_expires_at' => $expiresAt, 'updated_at' => now()]);

        return $updated ? $expiresAt : null;
    }

    /**
     * The user's current selection, one line per hold group.
     *
     * @return Collection<int, HoldLine>
     */
    public function linesFor(User $user): Collection
    {
        $tickets = Ticket::query()
            ->counterHold()
            ->where('held_by', $user->id)
            ->whereNotNull('hold_group')
            ->with(['draw:id,face_price', 'holdSetType:id,name'])
            ->orderBy('number')
            ->orderBy('id')
            ->get();

        return $this->buildLines($tickets);
    }

    /**
     * The lines of a phone reservation (still held, not yet sold).
     *
     * @return Collection<int, HoldLine>
     */
    public function linesForReservation(Reservation $reservation): Collection
    {
        $tickets = Ticket::query()
            ->where('reservation_id', $reservation->id)
            ->where('status', TicketStatus::Held->value)
            ->with(['draw:id,face_price', 'holdSetType:id,name'])
            ->orderBy('number')
            ->orderBy('id')
            ->get();

        return $this->buildLines($tickets);
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     * @return Collection<int, HoldLine>
     */
    private function buildLines(Collection $tickets): Collection
    {
        return $tickets->groupBy(fn (Ticket $t) => $t->hold_group ?? 'ticket-'.$t->id)->map(function (Collection $group) {
            /** @var Ticket $first */
            $first = $group->first();

            return new HoldLine(
                group: $first->hold_group ?? 'ticket-'.$first->id,
                drawId: $first->draw_id,
                setTypeId: $first->hold_set_type_id,
                setTypeName: $first->holdSetType?->name ?? ($group->count() > 1 ? 'Set' : 'Single'),
                number: $first->number,
                series: $group->pluck('series')->all(),
                ticketIds: $group->modelKeys(),
                unitPrice: (string) $first->draw->face_price,
                expiresAt: CarbonImmutable::instance($group->min('hold_expires_at')),
            );
        })->values();
    }

    /** @param  Collection<int, HoldLine>  $lines */
    public static function total(Collection $lines): string
    {
        return $lines->reduce(fn (string $sum, HoldLine $line) => bcadd($sum, $line->amount(), 2), '0.00');
    }

    private function unavailableReason(Ticket $ticket, User $user): string
    {
        $label = $ticket->label();

        return match (true) {
            $ticket->status === TicketStatus::Sold => "{$label} is already sold.",
            $ticket->isHeldBy($user) => "{$label} is already in your selection.",
            $ticket->status === TicketStatus::Held && $ticket->reservation_id !== null => "{$label} is reserved for a phone customer.",
            $ticket->status === TicketStatus::Held && $ticket->customer_request_id !== null => "{$label} is booked by a customer on the shared link (request #{$ticket->customer_request_id}). Reserve or decline it in Customer requests.",
            $ticket->status === TicketStatus::Held => "{$label} is being sold by ".($ticket->holder?->name ?? 'another counter').' right now.',
            default => "{$label} is not available ({$ticket->status->label()}).",
        };
    }
}
