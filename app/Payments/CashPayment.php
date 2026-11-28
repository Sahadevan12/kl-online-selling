<?php

namespace App\Payments;

use App\Enums\PaymentMethodType;
use App\Payments\Contracts\PaymentMethod;

class CashPayment implements PaymentMethod
{
    public function type(): PaymentMethodType
    {
        return PaymentMethodType::Cash;
    }

    public function label(): string
    {
        return 'Cash';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function rules(string $amount): array
    {
        return [
            'cashReceived' => ['required', 'numeric', 'decimal:0,2', 'gte:'.$amount, 'max:9999999'],
        ];
    }

    public function confirm(string $amount, array $input): PaymentResult
    {
        $received = number_format((float) ($input['cashReceived'] ?? 0), 2, '.', '');

        if (bccomp($received, $amount, 2) < 0) {
            return PaymentResult::failed($this->type(), $amount, 'Cash received ('.inr($received).') is less than the bill ('.inr($amount).').');
        }

        return PaymentResult::paid($this->type(), $amount, null, [
            'received' => $received,
            'change' => bcsub($received, $amount, 2),
        ]);
    }

    public static function change(string $amount, mixed $received): ?string
    {
        if (! is_numeric($received)) {
            return null;
        }

        return bcsub(number_format((float) $received, 2, '.', ''), $amount, 2);
    }
}
