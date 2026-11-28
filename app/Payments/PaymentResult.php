<?php

namespace App\Payments;

use App\Enums\PaymentMethodType;
use App\Enums\PaymentStatus;

final class PaymentResult
{
    /**
     * @param  array<string, mixed>  $payload  stored in payments.raw_payload
     */
    public function __construct(
        public readonly PaymentMethodType $method,
        public readonly PaymentStatus $status,
        public readonly string $amount,
        public readonly ?string $reference = null,
        public readonly array $payload = [],
        public readonly ?string $message = null,
    ) {}

    public static function paid(PaymentMethodType $method, string $amount, ?string $reference = null, array $payload = []): self
    {
        return new self($method, PaymentStatus::Paid, $amount, $reference, $payload);
    }

    public static function failed(PaymentMethodType $method, string $amount, string $message, array $payload = []): self
    {
        return new self($method, PaymentStatus::Failed, $amount, null, $payload, $message);
    }

    public function isPaid(): bool
    {
        return $this->status === PaymentStatus::Paid;
    }
}
