<?php

namespace App\Payments\Contracts;

use App\Enums\PaymentMethodType;
use App\Payments\PaymentResult;

/**
 * A way the customer pays at the counter.
 *
 * confirm() only checks what the staff member entered (cash received,
 * UTR) and reports paid / failed. It has no side effects: SaleService
 * marks tickets SOLD only after a paid result, inside one transaction.
 */
interface PaymentMethod
{
    public function type(): PaymentMethodType;

    public function label(): string;

    /** Whether the method can be offered right now (e.g. UPI needs a UPI ID in settings). */
    public function isAvailable(): bool;

    /**
     * Validation rules for the staff input, keyed like the checkout fields.
     *
     * @return array<string, mixed>
     */
    public function rules(string $amount): array;

    /**
     * @param  string  $amount  bill total, 2-decimal string
     * @param  array<string, mixed>  $input  validated staff input
     */
    public function confirm(string $amount, array $input): PaymentResult;
}
