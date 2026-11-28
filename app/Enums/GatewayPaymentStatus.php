<?php

namespace App\Enums;

/**
 * Our view of a gateway (YouPI-PG) session.
 *
 * observed   = the gateway saw the credit (bank SMS / email) – staff may complete the sale
 * reconciled = matched against an imported bank statement (final)
 * mismatch   = the observed amount differs from the bill – never completes
 */
enum GatewayPaymentStatus: string
{
    case Pending = 'pending';
    case Observed = 'observed';
    case Reconciled = 'reconciled';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Mismatch = 'mismatch';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for payment',
            self::Observed => 'Payment seen by gateway',
            self::Reconciled => 'Reconciled with bank statement',
            self::Failed => 'Failed',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
            self::Mismatch => 'Amount mismatch',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Observed => 'blue',
            self::Reconciled => 'green',
            default => 'red',
        };
    }

    /** Staff may complete the sale (they still confirm it themselves). */
    public function allowsCompletion(): bool
    {
        return $this === self::Observed || $this === self::Reconciled;
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Reconciled, self::Failed, self::Expired, self::Cancelled, self::Mismatch], true);
    }
}
