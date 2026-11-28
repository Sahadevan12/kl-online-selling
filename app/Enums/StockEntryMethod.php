<?php

namespace App\Enums;

enum StockEntryMethod: string
{
    case Range = 'range';
    case Set = 'set';
    case Import = 'import';
    case Seed = 'seed';

    public function label(): string
    {
        return match ($this) {
            self::Range => 'Range entry',
            self::Set => 'Set entry',
            self::Import => 'Excel / CSV import',
            self::Seed => 'Demo data',
        };
    }
}
