<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SaleStatus;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\Draw;
use App\Enums\PaymentMethodType;
use App\Models\GatewayPayment;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Ticket;
use App\Models\User;
use App\Payments\Contracts\PaymentMethod;
use App\Payments\PaymentResult;
use App\Support\HoldLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns a staff member's held selection into a sale, and cancels sales.
 *
 * Tickets become SOLD only after the payment is confirmed, and the whole
 * change (sale, items, payment, ticket status) happens in one transaction.
 * The price is always the draw's face value; it is never taken from input.
 */
class SaleService
{
    public function __construct(
        private readonly TicketHoldService $holds,
        private readonly InvoiceNumberService $invoices,
        private readonly ActivityLogger $logger,
        private readonly ReservationService $reservations,
    ) {}

    /**
     * Sell the seller's held selection, or (with $reservation) the tickets
     * of a phone reservation when the customer comes in to pay.
     *
     * @param  array{phone: string, name: string, notes?: ?string}  $customer
     * @param  array<string, mixed>  $paymentInput
     */
    public function completeSale(User $seller, array $customer, PaymentMethod $method, array $paymentInput, ?Reservation $reservation = null): Sale
    {
        if ($reservation && ! $reservation->fresh()?->isActive()) {
            throw new BusinessRuleException('This reservation has expired or is no longer active. Its tickets may have gone back to stock.');
        }

        $lines = $reservation ? $this->holds->linesForReservation($reservation) : $this->holds->linesFor($seller);

        if ($lines->isEmpty()) {
            throw new BusinessRuleException('Your selection is empty or its hold has expired. Pick the tickets again.');
        }

        $amount = TicketHoldService::total($lines);
        $result = $method->confirm($amount, $paymentInput);

        if (! $result->isPaid()) {
            throw new BusinessRuleException($result->message ?? 'Payment was not confirmed.');
        }

        return $this->finalise($seller, $lines, $customer, $result, $reservation);
    }

    /**
     * @param  Collection<int, HoldLine>  $lines
     * @param  array{phone: string, name: string, notes?: ?string}  $customerData
     */
    private function finalise(User $seller, Collection $lines, array $customerData, PaymentResult $result, ?Reservation $reservation): Sale
    {
        return DB::transaction(function () use ($seller, $lines, $customerData, $result, $reservation) {
            if ($reservation) {
                $reservation = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
                if (! $reservation->isActive()) {
                    throw new BusinessRuleException('This reservation is no longer active.');
                }
            }

            $drawIds = $lines->pluck('drawId')->unique();
            if ($drawIds->count() !== 1) {
                throw new BusinessRuleException('A sale can only contain tickets of one draw.');
            }

            $draw = Draw::query()->with('lottery')->whereKey($drawIds->first())->sharedLock()->firstOrFail();

            if (! $draw->isSellable()) {
                throw new BusinessRuleException("Sales for {$draw->draw_number} closed at {$draw->sale_close_at->format('h:i A')}. These tickets can't be sold.");
            }

            $ticketIds = $lines->flatMap(fn (HoldLine $l) => $l->ticketIds)->all();

            // Still held by this seller and not sold. An expired hold that
            // nobody else has taken is still safe to sell.
            $tickets = Ticket::query()
                ->whereIn('id', $ticketIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Counter sale: held by this seller (not a reservation).
            // Reservation sale: held for that reservation, whoever took the call.
            $heldForThisSale = fn (Ticket $t) => $reservation
                ? $t->reservation_id === $reservation->id
                : $t->held_by === $seller->id && $t->reservation_id === null;

            $lost = $tickets->filter(fn (Ticket $t) => $t->status !== TicketStatus::Held || ! $heldForThisSale($t) || $t->sale_id !== null || $t->draw_id !== $draw->id);
            if ($tickets->count() !== count($ticketIds) || $lost->isNotEmpty()) {
                throw new BusinessRuleException('Some tickets in this selection are no longer held for you ('.$lost->map->label()->take(5)->implode(', ').'). Go back and pick them again.');
            }

            // Price comes from the draw, never from the client.
            $unit = (string) $draw->face_price;
            $total = bcmul($unit, (string) count($ticketIds), 2);
            if (bccomp($total, $result->amount, 2) !== 0) {
                throw new BusinessRuleException('The bill total changed. Please review the selection again.');
            }

            $customer = Customer::updateOrCreate(
                ['phone' => $customerData['phone']],
                array_filter(['name' => $customerData['name'], 'notes' => $customerData['notes'] ?? null], fn ($v) => $v !== null && $v !== ''),
            );

            $sale = Sale::create([
                'invoice_no' => $this->invoices->next(),
                'draw_id' => $draw->id,
                'customer_id' => $customer->id,
                'total_amount' => $total,
                'payment_method' => $result->method,
                'payment_status' => PaymentStatus::Paid,
                'sold_by' => $seller->id,
                'status' => SaleStatus::Completed,
                'paid_at' => now(),
            ]);

            $now = now();
            $items = [];
            foreach ($lines as $line) {
                foreach ($line->ticketIds as $id) {
                    $ticket = $tickets[$id];
                    $items[] = [
                        'sale_id' => $sale->id,
                        'ticket_id' => $id,
                        'set_type_id' => $line->setTypeId,
                        'series' => $ticket->series,
                        'number' => $ticket->number,
                        'line_group' => $line->group,
                        'price' => $unit,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            SaleItem::insert($items);

            Payment::create([
                'sale_id' => $sale->id,
                'method' => $result->method,
                'reference' => $result->reference,
                'amount' => $total,
                'status' => PaymentStatus::Paid,
                'raw_payload' => $result->payload ?: null,
                'recorded_by' => $seller->id,
            ]);

            // Gateway payment: attach it to this sale exactly once.
            if ($result->method === PaymentMethodType::UpiGateway) {
                $linked = GatewayPayment::query()
                    ->where('payment_id', $result->reference)
                    ->whereNull('sale_id')
                    ->update(['sale_id' => $sale->id]);

                if ($linked !== 1) {
                    throw new BusinessRuleException('This gateway payment was already used for another sale.');
                }
            }

            $sold = Ticket::query()
                ->whereIn('id', $ticketIds)
                ->where('status', TicketStatus::Held->value)
                ->when($reservation,
                    fn ($q) => $q->where('reservation_id', $reservation->id),
                    fn ($q) => $q->where('held_by', $seller->id)->whereNull('reservation_id'))
                ->update(['status' => TicketStatus::Sold->value, 'sale_id' => $sale->id, 'updated_at' => $now] + Ticket::CLEARED_HOLD);

            if ($sold !== count($ticketIds)) {
                throw new BusinessRuleException('Could not mark every ticket as sold. Nothing was saved; please try again.');
            }

            if ($reservation) {
                $this->reservations->markConverted($reservation, $sale->id, $seller);
            }

            $this->logger->log('sale.completed', $sale, [
                'invoice_no' => $sale->invoice_no,
                'tickets' => $sold,
                'total' => $total,
                'method' => $result->method->value,
            ], $seller);

            return $sale;
        });
    }

    /**
     * Owner only (see SalePolicy::cancel): before the draw's sale close
     * time, put the tickets back into stock. Any refund is handled at the
     * counter; the payment row is kept for the record.
     */
    public function cancel(Sale $sale, User $by, string $reason): Sale
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new BusinessRuleException('Give a reason for cancelling.');
        }

        return DB::transaction(function () use ($sale, $by, $reason) {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($sale->isCancelled()) {
                throw new BusinessRuleException("{$sale->invoice_no} is already cancelled.");
            }

            $draw = Draw::query()->whereKey($sale->draw_id)->sharedLock()->firstOrFail();
            if ($draw->isFinal() || ! $draw->sale_close_at->isFuture()) {
                throw new BusinessRuleException("Sales for {$draw->draw_number} have closed, so this sale can no longer be cancelled.");
            }

            $restored = Ticket::query()
                ->where('sale_id', $sale->id)
                ->update(['status' => TicketStatus::Available->value, 'sale_id' => null, 'updated_at' => now()] + Ticket::CLEARED_HOLD);

            $sale->update([
                'status' => SaleStatus::Cancelled,
                'cancelled_by' => $by->id,
                'cancelled_at' => now(),
                'cancel_reason' => mb_substr($reason, 0, 255),
            ]);

            $this->logger->log('sale.cancelled', $sale, [
                'invoice_no' => $sale->invoice_no,
                'reason' => $reason,
                'tickets_restored' => $restored,
                'total' => (string) $sale->total_amount,
            ], $by);

            return $sale;
        });
    }
}
