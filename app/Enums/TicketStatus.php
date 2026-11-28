<?php

namespace App\Enums;

enum TicketStatus: string
{
    case Available = 'available';
    case Held = 'held';
    case Sold = 'sold';
    case Unsold = 'unsold';
    case Damaged = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Held => 'Held',
            self::Sold => 'Sold',
            self::Unsold => 'Unsold',
            self::Damaged => 'Damaged / missing',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Available => 'green',
            self::Held => 'amber',
            self::Sold => 'blue',
            self::Unsold => 'slate',
            self::Damaged => 'red',
        };
    }
}
