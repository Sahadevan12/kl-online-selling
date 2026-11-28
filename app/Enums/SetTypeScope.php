<?php

namespace App\Enums;

/** Which lottery category a set type can be used with (set_types.applies_to). */
enum SetTypeScope: string
{
    case Weekly = 'weekly';
    case Bumper = 'bumper';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Weekly => 'Weekly only',
            self::Bumper => 'Bumper only',
            self::Both => 'Weekly and bumper',
        };
    }

    public function covers(LotteryCategory $category): bool
    {
        return $this === self::Both || $this->value === $category->value;
    }
}
