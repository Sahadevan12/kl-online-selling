<?php

namespace App\Payments;

use App\Enums\PaymentMethodType;
use App\Exceptions\BusinessRuleException;
use App\Payments\Contracts\PaymentMethod;
use Illuminate\Contracts\Container\Container;

/**
 * Knows which payment methods exist and which are switched on.
 * The UPI gateway driver is added in Phase 5.
 */
class PaymentMethodRegistry
{
    /** @var array<string, class-string<PaymentMethod>> */
    protected array $drivers = [
        'cash' => CashPayment::class,
        'upi_manual' => ManualUpiPayment::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function get(PaymentMethodType|string $type): PaymentMethod
    {
        $key = $type instanceof PaymentMethodType ? $type->value : $type;

        if (! isset($this->drivers[$key])) {
            throw new BusinessRuleException('Unknown payment method.');
        }

        return $this->container->make($this->drivers[$key]);
    }

    /** @return array<string, PaymentMethod> available methods keyed by type value */
    public function available(): array
    {
        $methods = [];
        foreach (array_keys($this->drivers) as $key) {
            $method = $this->get($key);
            if ($method->isAvailable()) {
                $methods[$key] = $method;
            }
        }

        return $methods;
    }
}
