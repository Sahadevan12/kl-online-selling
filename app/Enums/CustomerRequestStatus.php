<?php

namespace App\Enums;

enum CustomerRequestStatus: string
{
    case New = 'new';
    case Reserved = 'reserved';
    case Declined = 'declined';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Reserved => 'Reserved',
            self::Declined => 'Declined',
            self::Expired => 'Expired',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'amber',
            self::Reserved => 'green',
            self::Declined => 'red',
            self::Expired => 'slate',
        };
    }
}
