<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Draw;
use App\Models\Reservation;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Phone reservations. Staff pick tickets on the sell screen as usual and
 * reserve them instead of taking payment. The tickets stay held until the
 * reservation expires (settings.reservation_hours, never past the draw's
 * sale close). Converting = selling them through SaleService.
 */
class ReservationService
{
    public function __construct(
        private readonly TicketHoldService $holds,
        private readonly SettingsService $settings,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array{phone: string, name: string, notes?: ?string}  $customerData
     */
    public function createFromSelection(User $user, array $customerData, ?string $notes = null): Reservation
    {
        $lines = $this->holds->linesFor($user);

        if ($lines->isEmpty()) {
            throw new BusinessRuleException('Your selection is empty or its hold expired. Pick the tickets again.');
        }

        return DB::transaction(function () use ($user, $lines, $customerData, $notes) {
            $draw = Draw::query()->whereKey($lines->first()->drawId)->sharedLock()->firstOrFail();

            if (! $draw->isSellable()) {
                throw new BusinessRuleException("Sales for {$draw->draw_number} are closed, so its tickets can't be reserved.");
            }

            $ticketIds = $lines->flatMap(fn ($l) => $l->ticketIds)->all();
            $tickets = Ticket::query()->whereIn('id', $ticketIds)->lockForUpdate()->get();

            $ok = $tickets->count() === count($ticketIds) && $tickets->every(
                fn (Ticket $t) => $t->status === TicketStatus::Held && $t->held_by === $user->id && $t->reservation_id === null && $t->draw_id === $draw->id
            );
            if (! $ok) {
                throw new BusinessRuleException('Some tickets are no longer held for you. Go back and pick them again.');
            }

            $hours = max(1, (int) $this->settings->get('reservation_hours', 4));
            $expiresAt = CarbonImmutable::now()->addHours($hours)->startOfMinute();
            if ($expiresAt->greaterThan($draw->sale_close_at)) {
                $expiresAt = CarbonImmutable::instance($draw->sale_close_at);
            }

            $customer = Customer::updateOrCreate(
                ['phone' => $customerData['phone']],
                array_filter(['name' => $customerData['name'], 'notes' => $customerData['notes'] ?? null], fn ($v) => filled($v)),
            );

            $reservation = Reservation::create([
                'customer_id' => $customer->id,
                'draw_id' => $draw->id,
                'status' => ReservationStatus::Active,
                'expires_at' => $expiresAt,
                'created_by' => $user->id,
                'notes' => $notes ? mb_substr($notes, 0, 255) : null,
                'total_amount' => bcmul((string) $draw->face_price, (string) count($ticketIds), 2),
                'ticket_count' => count($ticketIds),
            ]);

            Ticket::query()->whereIn('id', $ticketIds)->update([
                'reservation_id' => $reservation->id,
                'hold_expires_at' => $expiresAt,
                'updated_at' => now(),
            ]);

            $this->logger->log('reservation.created', $reservation, [
                'customer' => $customer->phone,
                'draw' => $draw->draw_number,
                'tickets' => count($ticketIds),
                'expires_at' => $expiresAt->toDateTimeString(),
            ], $user);

            return $reservation;
        });
    }

    /** Release the tickets now (customer called to cancel, or wrong tickets). */
    public function cancel(Reservation $reservation, User $by, ?string $reason = null): Reservation
    {
        return DB::transaction(function () use ($reservation, $by, $reason) {
            $reservation = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if ($reservation->status !== ReservationStatus::Active) {
                throw new BusinessRuleException("This reservation is already {$reservation->status->label()}.");
            }

            $released = $this->releaseTickets($reservation);
            $reservation->update(['status' => ReservationStatus::Cancelled]);

            $this->logger->log('reservation.cancelled', $reservation, ['released' => $released, 'reason' => $reason], $by);

            return $reservation;
        });
    }

    /**
     * Expire every active reservation past its time and put its tickets back.
     * Scheduled every minute (luckydesk:expire-reservations) and run lazily
     * by the reservations screen.
     */
    public function expireDue(): int
    {
        $expired = 0;

        Reservation::query()->active()->where('expires_at', '<=', now())->pluck('id')->each(function (int $id) use (&$expired) {
            DB::transaction(function () use ($id, &$expired) {
                $reservation = Reservation::query()->whereKey($id)->lockForUpdate()->first();

                if (! $reservation || $reservation->status !== ReservationStatus::Active || $reservation->expires_at->isFuture()) {
                    return;
                }

                $released = $this->releaseTickets($reservation);
                $reservation->update(['status' => ReservationStatus::Expired]);
                $this->logger->log('reservation.expired', $reservation, ['released' => $released]);
                $expired++;
            });
        });

        return $expired;
    }

    /** Called by SaleService after the reservation's tickets were sold. */
    public function markConverted(Reservation $reservation, int $saleId, User $by): void
    {
        $reservation->update(['status' => ReservationStatus::Converted, 'converted_sale_id' => $saleId]);
        $this->logger->log('reservation.converted', $reservation, ['sale_id' => $saleId], $by);
    }

    /**
     * WhatsApp message confirming the reservation to the customer.
     */
    public function whatsappUrl(Reservation $reservation): string
    {
        $reservation->loadMissing(['customer', 'draw.lottery']);
        $lines = $this->holds->linesForReservation($reservation);

        $rows = $lines->map(fn ($l) => '• '.($l->isSet() ? "{$l->setTypeName} {$l->number}" : "{$l->series[0]} {$l->number}").' – '.inr($l->amount()))->implode("\n");

        $text = '*'.setting('shop_name')."*\n"
            ."Tickets reserved for {$reservation->customer->name}\n"
            ."{$reservation->draw->lottery->name} {$reservation->draw->draw_number} · Draw {$reservation->draw->draw_date->format('d M Y')}\n\n"
            .$rows."\n\n"
            .'*Total: '.inr($reservation->total_amount)."*\n"
            .'Please collect and pay at the shop before '.$reservation->expires_at->format('h:i A, d M').'. Unpaid tickets are released after that.';

        return 'https://wa.me/91'.$reservation->customer->phone.'?text='.rawurlencode($text);
    }

    private function releaseTickets(Reservation $reservation): int
    {
        return Ticket::query()
            ->where('reservation_id', $reservation->id)
            ->where('status', TicketStatus::Held->value)
            ->whereNull('sale_id')
            ->update(['status' => TicketStatus::Available->value, 'updated_at' => now()] + Ticket::CLEARED_HOLD);
    }
}
