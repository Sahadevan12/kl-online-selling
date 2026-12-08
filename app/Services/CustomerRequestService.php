<?php

namespace App\Services;

use App\Enums\CustomerRequestStatus;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\TicketsTakenException;
use App\Models\CustomerRequest;
use App\Models\Draw;
use App\Models\Reservation;
use App\Models\SetType;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Requests sent by customers from the shared stock link.
 *
 * Counter-only rule: no payment. Sending a request holds its tickets at once
 * (so two customers can't book the same ticket) until staff Reserve it
 * (it becomes a phone reservation, customer pays at the shop), Decline it,
 * or the draw's sale closes.
 */
class CustomerRequestService
{
    public const MAX_ITEMS = 10;

    public const MAX_TICKETS = 60;

    /** Bookings one phone may have waiting for the shop, per draw. */
    public const MAX_OPEN_PER_PHONE = 3;

    public function __construct(
        private readonly TicketHoldService $holds,
        private readonly ReservationService $reservations,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Check what the customer picked against current stock.
     *
     * @param  list<array{set_type_id?: mixed, number?: mixed, series?: mixed}>  $items
     * @return array{lines: list<array{set_type_id: int, set_type: string, number: string, series: list<string>, tickets: int}>, unavailable: list<string>, keys: list<string>}
     */
    public function check(Draw $draw, array $items, ?int $ownRequestId = null): array
    {
        $draw->loadMissing('lottery.setSeries');
        $types = SetType::query()->active()->forCategory($draw->lottery->category)->get()->keyBy('id');

        $lines = [];
        $unavailable = [];
        $keys = [];
        $seen = [];

        foreach (array_slice($items, 0, self::MAX_ITEMS + 1) as $item) {
            $type = $types->get((int) ($item['set_type_id'] ?? 0));
            $number = (string) ($item['number'] ?? '');

            if (! $type || ! preg_match('/^\d{6}$/', $number)) {
                throw new BusinessRuleException('Some selected tickets are not valid. Please select again.');
            }

            $series = $type->isSingle() ? [strtoupper((string) ($item['series'] ?? ''))] : $type->seriesFor($draw->lottery);
            if ($series === [] || array_diff($series, $draw->series())) {
                throw new BusinessRuleException('Some selected tickets are not valid. Please select again.');
            }

            foreach ($series as $s) {
                if (isset($seen[$s.$number])) {
                    throw new BusinessRuleException("{$s} {$number} is selected twice.");
                }
                $seen[$s.$number] = true;
            }

            $label = $type->isSingle() ? "{$series[0]} {$number}" : "{$type->name} {$number}";

            $free = Ticket::query()
                ->where('draw_id', $draw->id)
                ->where('number', $number)
                ->whereIn('series', $series)
                ->where(fn ($q) => $q
                    ->where(fn ($s) => $s->sellable()->whereNull('reservation_id'))
                    ->when($ownRequestId, fn ($o) => $o->orWhere(fn ($h) => $h->where('customer_request_id', $ownRequestId)->where('status', TicketStatus::Held->value)->whereNull('reservation_id'))))
                ->count();

            if ($free !== count($series)) {
                $unavailable[] = $label;
                $keys[] = self::cardKey($type, $number, $series);

                continue;
            }

            $lines[] = [
                'set_type_id' => $type->id,
                'set_type' => $type->name,
                'number' => $number,
                'series' => array_values($series),
                'tickets' => count($series),
            ];
        }

        return ['lines' => $lines, 'unavailable' => $unavailable, 'keys' => $keys];
    }

    /** The customer page's key for a card: "type:number" (sets) or "type:number:series" (singles). */
    public static function cardKey(SetType $type, string $number, array $series): string
    {
        return $type->id.':'.$number.($type->isSingle() ? ':'.$series[0] : '');
    }

    /**
     * Customer submits the request (public link).
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function submit(Draw $draw, string $name, string $phone, array $items, ?string $ip = null): CustomerRequest
    {
        if (! $draw->isSellable()) {
            throw new BusinessRuleException('Sales for this draw are closed.');
        }

        if ($items === [] || count($items) > self::MAX_ITEMS) {
            throw new BusinessRuleException('Select between 1 and '.self::MAX_ITEMS.' items.');
        }

        $result = $this->check($draw, $items);

        if ($result['unavailable']) {
            throw new TicketsTakenException($result['unavailable'], $result['keys']);
        }

        $tickets = array_sum(array_column($result['lines'], 'tickets'));
        if ($tickets > self::MAX_TICKETS) {
            throw new BusinessRuleException('Please request at most '.self::MAX_TICKETS.' tickets at a time.');
        }

        $types = SetType::query()->whereIn('id', array_column($result['lines'], 'set_type_id'))->get()->keyBy('id');

        // Many customers book at the same moment: lock the rows, check again,
        // and hold them for this request, all in one go.
        $request = DB::transaction(function () use ($draw, $name, $phone, $ip, $result, $tickets, $types) {
            $draw = Draw::query()->whereKey($draw->id)->sharedLock()->firstOrFail();
            if (! $draw->isSellable()) {
                throw new BusinessRuleException('Sales for this draw are closed.');
            }

            $open = CustomerRequest::query()->open()->where('draw_id', $draw->id)->where('phone', $phone)->count();
            if ($open >= self::MAX_OPEN_PER_PHONE) {
                throw new BusinessRuleException('You already have '.$open.' bookings waiting for the shop for this draw. Please wait for the shop to confirm them on WhatsApp.');
            }

            $rows = Ticket::query()
                ->where('draw_id', $draw->id)
                ->whereIn('number', array_unique(array_column($result['lines'], 'number')))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Ticket $t) => $t->series.'|'.$t->number);

            $labels = [];
            $keys = [];
            $hold = [];
            foreach ($result['lines'] as $i => $line) {
                $mine = collect($line['series'])->map(fn ($s) => $rows->get($s.'|'.$line['number']));
                if ($mine->contains(fn (?Ticket $t) => ! $t || ! $t->isSellableNow() || $t->reservation_id !== null)) {
                    $type = $types->get($line['set_type_id']);
                    $labels[] = $line['tickets'] === 1 ? "{$line['series'][0]} {$line['number']}" : "{$line['set_type']} {$line['number']}";
                    $keys[] = self::cardKey($type, $line['number'], $line['series']);

                    continue;
                }
                $hold[$i] = $mine->pluck('id')->all();
            }
            if ($labels) {
                throw new TicketsTakenException($labels, $keys);
            }

            $request = CustomerRequest::create([
                'draw_id' => $draw->id,
                'name' => $name,
                'phone' => $phone,
                'items' => $result['lines'],
                'ticket_count' => $tickets,
                'total_amount' => bcmul((string) $draw->face_price, (string) $tickets, 2),
                'status' => CustomerRequestStatus::New,
                'ip_address' => $ip,
            ]);

            foreach ($hold as $i => $ids) {
                Ticket::query()->whereIn('id', $ids)->update([
                    'status' => TicketStatus::Held->value,
                    'held_by' => null,
                    'hold_expires_at' => $draw->sale_close_at,
                    'hold_group' => 'request-'.$request->id,
                    'hold_set_type_id' => $result['lines'][$i]['set_type_id'],
                    'reservation_id' => null,
                    'customer_request_id' => $request->id,
                    'updated_at' => now(),
                ]);
            }

            return $request;
        }, 3);

        $this->logger->log('customer_request.created', null, ['request_id' => $request->id, 'draw' => $draw->draw_number, 'tickets' => $tickets]);

        return $request;
    }

    /**
     * Staff accept: hold the tickets and turn them into a phone reservation.
     * Uses the normal hold service, so the usual locking rules apply.
     */
    public function reserve(CustomerRequest $request, User $staff): Reservation
    {
        if ($this->holds->linesFor($staff)->isNotEmpty()) {
            throw new BusinessRuleException('Finish or clear your own sell-screen selection first.');
        }

        try {
            // One transaction: the booking's own hold passes straight to the
            // reservation, so nobody can grab the tickets in between.
            return DB::transaction(fn () => $this->reserveLocked($request, $staff));
        } catch (Throwable $e) {
            $this->holds->releaseAll($staff);

            throw $e;
        }
    }

    private function reserveLocked(CustomerRequest $request, User $staff): Reservation
    {
        $request = CustomerRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

        if ($request->status !== CustomerRequestStatus::New) {
            throw new BusinessRuleException("This request is already {$request->status->label()}.");
        }

        $this->releaseHold($request);

        $draw = Draw::with('lottery.setSeries')->findOrFail($request->draw_id);
        $types = SetType::query()->whereIn('id', array_column($request->items, 'set_type_id'))->get()->keyBy('id');

        try {
            foreach ($request->items as $line) {
                $type = $types->get($line['set_type_id']) ?? throw new BusinessRuleException('A set type in this request no longer exists.');

                if ($type->isSingle()) {
                    $ticket = Ticket::query()->where(['draw_id' => $draw->id, 'number' => $line['number'], 'series' => $line['series'][0]])->first()
                        ?? throw new BusinessRuleException("{$line['series'][0]} {$line['number']} is no longer in stock.");
                    $this->holds->holdSingle($staff, $draw, $ticket, $type);
                } else {
                    $this->holds->holdSet($staff, $draw, $type, $line['number']);
                }
            }

            $reservation = $this->reservations->createFromSelection(
                $staff,
                ['phone' => $request->phone, 'name' => $request->name],
                "From customer link (request #{$request->id})",
            );
        } catch (BusinessRuleException $e) {
            throw new BusinessRuleException('Could not reserve: '.$e->getMessage());
        }

        $request->update([
            'status' => CustomerRequestStatus::Reserved,
            'handled_by' => $staff->id,
            'handled_at' => now(),
            'reservation_id' => $reservation->id,
        ]);

        $this->logger->log('customer_request.reserved', $reservation, ['request_id' => $request->id], $staff);

        return $reservation;
    }

    public function decline(CustomerRequest $request, User $staff, ?string $note = null): void
    {
        if ($request->fresh()->status !== CustomerRequestStatus::New) {
            throw new BusinessRuleException("This request is already {$request->fresh()->status->label()}.");
        }

        DB::transaction(function () use ($request, $staff, $note) {
            $this->releaseHold($request);
            $request->update([
                'status' => CustomerRequestStatus::Declined,
                'handled_by' => $staff->id,
                'handled_at' => now(),
                'staff_note' => $note ? mb_substr($note, 0, 255) : null,
            ]);
        });

        $this->logger->log('customer_request.declined', null, ['request_id' => $request->id, 'note' => $note], $staff);
    }

    /** New requests whose draw can no longer be sold. */
    public function expireStale(): int
    {
        $ids = CustomerRequest::query()
            ->open()
            ->whereHas('draw', fn ($q) => $q->where(fn ($w) => $w->where('status', '!=', 'on_sale')->orWhere('sale_close_at', '<=', now())))
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($ids) {
            $this->releaseHoldOf($ids->all());

            return CustomerRequest::query()->whereIn('id', $ids)->update(['status' => CustomerRequestStatus::Expired->value, 'updated_at' => now()]);
        });
    }

    /** Give the tickets a booking holds back to stock. */
    public function releaseHold(CustomerRequest $request): int
    {
        return $this->releaseHoldOf([$request->id]);
    }

    /** @param  list<int>  $requestIds */
    private function releaseHoldOf(array $requestIds): int
    {
        return Ticket::query()
            ->whereIn('customer_request_id', $requestIds)
            ->where('status', TicketStatus::Held->value)
            ->whereNull('reservation_id')
            ->whereNull('sale_id')
            ->update(['status' => TicketStatus::Available->value, 'updated_at' => now()] + Ticket::CLEARED_HOLD);
    }

    /** WhatsApp reply when the request can't be met. */
    public function declineWhatsappUrl(CustomerRequest $request): string
    {
        $request->loadMissing('draw.lottery');

        $text = '*'.setting('shop_name')."*\n"
            ."Sorry {$request->name}, we couldn't reserve your {$request->draw->lottery->name} {$request->draw->draw_number} tickets"
            .($request->staff_note ? " ({$request->staff_note})" : '').".\n"
            .'Please check the list again or call '.(setting('phone') ?: 'the shop').'.';

        return 'https://wa.me/91'.$request->phone.'?text='.rawurlencode($text);
    }
}
