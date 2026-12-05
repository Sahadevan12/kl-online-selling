<?php

namespace App\Support;

use App\Enums\LotteryCategory;
use App\Services\SettingsService;

/**
 * Which lottery categories this shop sells (Settings → What this shop
 * sells): weekly and bumper, weekly only, or bumper only. Screens list
 * only lotteries and draws of these categories.
 */
final class ShopLotteries
{
    public const OPTIONS = [
        'all' => 'Weekly and bumper',
        'weekly' => 'Weekly only',
        'bumper' => 'Bumper only',
    ];

    public static function mode(): string
    {
        $mode = (string) app(SettingsService::class)->get('sells', 'all');

        return array_key_exists($mode, self::OPTIONS) ? $mode : 'all';
    }

    /** @return list<LotteryCategory> */
    public static function categories(): array
    {
        return match (self::mode()) {
            'weekly' => [LotteryCategory::Weekly],
            'bumper' => [LotteryCategory::Bumper],
            default => LotteryCategory::cases(),
        };
    }

    public static function sells(LotteryCategory $category): bool
    {
        return in_array($category, self::categories(), true);
    }

    public static function sellsAll(): bool
    {
        return self::mode() === 'all';
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (LotteryCategory $c) => $c->value, self::categories());
    }
}
