<?php

namespace App\Enums;

enum PaymentMethodType: string
{
    case Cash = 'cash';
    case UpiManual = 'upi_manual';
    case UpiGateway = 'upi_gateway';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::UpiManual => 'UPI',
            self::UpiGateway => 'UPI (gateway)',
        };
    }
}
