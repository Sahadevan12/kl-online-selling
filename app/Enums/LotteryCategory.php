<?php

namespace App\Enums;

enum LotteryCategory: string
{
    case Weekly = 'weekly';
    case Bumper = 'bumper';

    public function label(): string
    {
        return match ($this) {
            self::Weekly => 'Weekly',
            self::Bumper => 'Bumper',
        };
    }

    /** Typical number of series printed for this category. */
    public function defaultSeriesCount(): int
    {
        return match ($this) {
            self::Weekly => 12,
            self::Bumper => 10,
        };
    }
}
