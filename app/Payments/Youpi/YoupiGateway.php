<?php

namespace App\Payments\Youpi;

use App\Enums\GatewayPaymentStatus;
use App\Models\Draw;
use App\Models\GatewayPayment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Opens YouPI-PG checkout sessions for the counter and keeps our
 * gateway_payments rows in sync from webhooks and status polling.
 * It never sells tickets: staff complete the sale (GatewayPayment driver).
 */
class YoupiGateway
{
    public function __construct(
        private readonly YoupiClient $client,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array{phone?: string, name?: string}  $customer
     */
    public function start(User $user, Draw $draw, string $amount, array $customer = [], ?Reservation $reservation = null): GatewayPayment
    {
        $orderId = 'LD-'.Str::upper((string) Str::ulid());

        $data = $this->client->createPayment(
            $orderId,
            $amount,
            ['name' => $customer['name'] ?? null, 'phoneNumber' => $customer['phone'] ?? null],
            "Lottery tickets {$draw->draw_number}",
            ['draw' => $draw->draw_number, 'reservation_id' => $reservation?->id, 'staff' => $user->name],
        );

        $payment = GatewayPayment::create([
            'provider' => 'youpi',
            'payment_id' => (string) $data['paymentId'],
            'order_id' => $orderId,
            'amount' => $amount,
            'status' => GatewayPaymentStatus::Pending,
            'checkout_url' => $data['checkoutUrl'] ?? null,
            'user_id' => $user->id,
            'draw_id' => $draw->id,
            'reservation_id' => $reservation?->id,
            'raw' => $data,
        ]);

        $this->logger->log('gateway.started', null, ['payment_id' => $payment->payment_id, 'order_id' => $orderId, 'amount' => $amount], $user);

        return $payment;
    }

    /**
     * Ask the gateway for the latest status (fallback when webhooks can't
     * reach us). Throttled to one call per payment every few seconds.
     */
    public function refresh(GatewayPayment $payment): GatewayPayment
    {
        if ($payment->status->isFinal() || $payment->sale_id) {
            return $payment;
        }

        if (! Cache::add('youpi-poll:'.$payment->id, true, now()->addSeconds(5))) {
            return $payment->fresh();
        }

        try {
            $data = $this->client->status($payment->payment_id);
        } catch (Throwable) {
            return $payment->fresh(); // keep waiting; webhook may still arrive
        }

        return $this->apply($payment, $data['status'] ?? null, $data);
    }

    /** Staff closed the QR / customer walked away. Best effort on the gateway side. */
    public function cancel(GatewayPayment $payment): void
    {
        if ($payment->sale_id || $payment->status->allowsCompletion()) {
            return; // money may have arrived: keep the record
        }

        try {
            $this->client->cancel($payment->payment_id);
        } catch (Throwable) {
            // The session also expires on its own.
        }

        $payment->update(['status' => GatewayPaymentStatus::Cancelled]);
    }

    /**
     * Apply a verified webhook. Returns null for duplicates / unknown payments.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhook(array $payload, ?string $deliveryId, ?string $eventHeader = null): ?GatewayPayment
    {
        $event = (string) ($payload['event'] ?? $eventHeader ?? '');
        $deliveryId = $deliveryId ?: (string) ($payload['deliveryId'] ?? '');

        if ($deliveryId !== '') {
            $fresh = DB::table('gateway_webhook_deliveries')->insertOrIgnore([
                'provider' => 'youpi',
                'delivery_id' => mb_substr($deliveryId, 0, 64),
                'event' => mb_substr($event, 0, 32),
                'payment_id' => isset($payload['paymentId']) ? mb_substr((string) $payload['paymentId'], 0, 64) : null,
                'created_at' => now(),
            ]);

            if ($fresh === 0) {
                return null; // already processed (gateway retry)
            }
        }

        $payment = GatewayPayment::query()
            ->when(isset($payload['paymentId']), fn ($q) => $q->where('payment_id', (string) $payload['paymentId']))
            ->when(! isset($payload['paymentId']) && isset($payload['orderId']), fn ($q) => $q->where('order_id', (string) $payload['orderId']))
            ->first();

        if (! $payload || (! isset($payload['paymentId']) && ! isset($payload['orderId'])) || ! $payment) {
            $this->logger->log('gateway.webhook_unmatched', null, ['event' => $event, 'payment_id' => $payload['paymentId'] ?? null, 'order_id' => $payload['orderId'] ?? null]);

            return null;
        }

        $payment = $this->apply($payment, $event, $payload);

        $this->logger->log('gateway.webhook', $payment->sale, [
            'event' => $event,
            'payment_id' => $payment->payment_id,
            'status' => $payment->status->value,
            'utr' => $payment->utr,
            'settlement' => $payment->settlement_state,
        ]);

        return $payment;
    }

    /**
     * Map a gateway status/event onto our row. Never downgrades an observed
     * or reconciled payment, and flags a different amount as a mismatch.
     *
     * @param  array<string, mixed>  $data
     */
    private function apply(GatewayPayment $payment, ?string $event, array $data): GatewayPayment
    {
        return DB::transaction(function () use ($payment, $event, $data) {
            $payment = GatewayPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $event = strtoupper((string) $event);

            $updates = ['raw' => $data, 'last_event' => $event ?: $payment->last_event];

            if (! empty($data['utr'])) {
                $updates['utr'] = mb_substr((string) $data['utr'], 0, 32);
            }
            if (isset($data['verificationLevel'])) {
                $updates['verification_level'] = max($payment->verification_level, (int) $data['verificationLevel']);
            }
            if (! empty($data['settlementState'])) {
                $updates['settlement_state'] = (string) $data['settlementState'];
            }

            $amount = $data['amount'] ?? null;
            if ($amount !== null && is_numeric($amount) && bccomp(number_format((float) $amount, 2, '.', ''), (string) $payment->amount, 2) !== 0) {
                $updates['status'] = GatewayPaymentStatus::Mismatch;
                $payment->update($updates);

                return $payment;
            }

            $current = $payment->status;
            $next = match (true) {
                $event === 'RECONCILED' || ($data['settlementState'] ?? null) === 'RECONCILED' => GatewayPaymentStatus::Reconciled,
                in_array($event, ['OBSERVED_SUCCESS', 'SUCCESS'], true) => GatewayPaymentStatus::Observed,
                $event === 'FAILED' => GatewayPaymentStatus::Failed,
                $event === 'EXPIRED' => GatewayPaymentStatus::Expired,
                $event === 'CANCELLED' => GatewayPaymentStatus::Cancelled,
                default => $current,
            };

            // Never step back from "money seen" to waiting/failed.
            if ($current === GatewayPaymentStatus::Reconciled || ($current === GatewayPaymentStatus::Observed && $next !== GatewayPaymentStatus::Reconciled)) {
                $next = $current;
            }
            if ($current === GatewayPaymentStatus::Mismatch) {
                $next = $current;
            }

            $updates['status'] = $next;
            $payment->update($updates);

            return $payment;
        });
    }
}
