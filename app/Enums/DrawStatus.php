<?php

namespace App\Enums;

enum DrawStatus: string
{
    case Draft = 'draft';
    case OnSale = 'on_sale';
    case Closed = 'closed';
    case Resulted = 'resulted';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::OnSale => 'On sale',
            self::Closed => 'Closed',
            self::Resulted => 'Resulted',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'slate',
            self::OnSale => 'green',
            self::Closed => 'amber',
            self::Resulted => 'violet',
        };
    }

    /** Closed and resulted draws are final: no stock changes, no sales. */
    public function isFinal(): bool
    {
        return $this === self::Closed || $this === self::Resulted;
    }
}
