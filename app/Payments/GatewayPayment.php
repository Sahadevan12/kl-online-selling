<?php

namespace App\Payments;

use App\Enums\PaymentMethodType;
use App\Models\GatewayPayment as GatewaySession;
use App\Payments\Contracts\PaymentMethod;
use App\Payments\Youpi\YoupiClient;

/**
 * UPI through a self-hosted YouPI-PG gateway (optional, off by default).
 *
 * The counter shows YouPI's checkout QR. The gateway reports what it sees
 * (webhook or status poll). The sale can be completed only once the gateway
 * has observed the exact amount, and only by a staff member pressing
 * "complete sale" – the gateway alone never sells tickets.
 */
class GatewayPayment implements PaymentMethod
{
    public function __construct(private readonly YoupiClient $client) {}

    public function type(): PaymentMethodType
    {
        return PaymentMethodType::UpiGateway;
    }

    public function label(): string
    {
        return 'UPI gateway (YouPI)';
    }

    public function isAvailable(): bool
    {
        return (bool) config('luckydesk.youpi.enabled') && $this->client->isConfigured();
    }

    public function rules(string $amount): array
    {
        return [
            'gatewayPaymentId' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * @param  array{gatewayPaymentId?: string, userId?: int}  $input  userId is added by the component, never from the browser
     */
    public function confirm(string $amount, array $input): PaymentResult
    {
        $session = GatewaySession::query()
            ->where('payment_id', (string) ($input['gatewayPaymentId'] ?? ''))
            ->where('user_id', (int) ($input['userId'] ?? 0))
            ->first();

        if (! $session) {
            return PaymentResult::failed($this->type(), $amount, 'Show the gateway QR first.');
        }

        if ($session->sale_id) {
            return PaymentResult::failed($this->type(), $amount, 'This gateway payment is already attached to another sale.');
        }

        if (bccomp((string) $session->amount, $amount, 2) !== 0) {
            return PaymentResult::failed($this->type(), $amount, 'The bill changed after the QR was shown. Generate a new QR for '.inr($amount).'.');
        }

        if (! $session->status->allowsCompletion()) {
            return PaymentResult::failed($this->type(), $amount, 'The gateway has not seen this payment yet ('.$session->status->label().'). Check the bank app, or use "UPI (scan QR)" with the UTR.');
        }

        return PaymentResult::paid($this->type(), $amount, $session->payment_id, [
            'gateway' => 'youpi',
            'payment_id' => $session->payment_id,
            'order_id' => $session->order_id,
            'utr' => $session->utr,
            'verification_level' => $session->verification_level,
            'settlement_state' => $session->settlement_state,
            'gateway_status' => $session->status->value,
        ]);
    }
}
