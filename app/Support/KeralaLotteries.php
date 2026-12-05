<?php

namespace App\Support;

use App\Enums\LotteryCategory;
use App\Models\Lottery;

/**
 * The Kerala State lotteries, used by the "Add Kerala lotteries" button and
 * the seeder. Prices, prizes and series are starting values: the owner
 * checks them against the printed tickets and edits them on the
 * Lotteries page.
 */
final class KeralaLotteries
{
    /** @return list<array{name: string, code: string, category: LotteryCategory, draw_day: ?int, draw_month: ?int, face_price: int, first_prize: string, series: list<string>}> */
    public static function all(): array
    {
        $weekly = [
            // name, code, day (0 = Sunday)
            ['Bhagyathara', 'BT', 1],
            ['Sthree Sakthi', 'SS', 2],
            ['Dhanalekshmi', 'DL', 3],
            ['Karunya Plus', 'KN', 4],
            ['Suvarna Keralam', 'SK', 5],
            ['Karunya', 'KR', 6],
            ['Samrudhi', 'SM', 0],
        ];

        $bumpers = [
            // name, code, month, price, first prize
            ['Christmas New Year Bumper', 'XB', 1, 400, '₹20 Crore'],
            ['Summer Bumper', 'SB', 3, 250, '₹10 Crore'],
            ['Vishu Bumper', 'VB', 5, 300, '₹12 Crore'],
            ['Monsoon Bumper', 'MB', 7, 250, '₹10 Crore'],
            ['Thiruvonam Bumper', 'TB', 9, 500, '₹25 Crore'],
            ['Pooja Bumper', 'PB', 11, 300, '₹12 Crore'],
        ];

        $list = [];
        foreach ($weekly as [$name, $code, $day]) {
            $list[] = [
                'name' => $name, 'code' => $code, 'category' => LotteryCategory::Weekly,
                'draw_day' => $day, 'draw_month' => null,
                'face_price' => 50, 'first_prize' => '₹1 Crore',
                'series' => Lottery::suggestSeries($code, LotteryCategory::Weekly->defaultSeriesCount()),
            ];
        }
        foreach ($bumpers as [$name, $code, $month, $price, $prize]) {
            $list[] = [
                'name' => $name, 'code' => $code, 'category' => LotteryCategory::Bumper,
                'draw_day' => null, 'draw_month' => $month,
                'face_price' => $price, 'first_prize' => $prize,
                'series' => Lottery::suggestSeries($code, LotteryCategory::Bumper->defaultSeriesCount()),
            ];
        }

        return $list;
    }

    /** Lotteries from the list that this shop doesn't have yet (matched by code or name). */
    public static function missing(): array
    {
        $codes = Lottery::query()->pluck('code')->map(fn ($c) => strtoupper($c))->all();
        $names = Lottery::query()->pluck('name')->map(fn ($n) => self::key($n))->all();

        return array_values(array_filter(self::all(), fn (array $l) => ShopLotteries::sells($l['category'])
            && ! in_array($l['code'], $codes, true) && ! in_array(self::key($l['name']), $names, true)));
    }

    /**
     * Add the missing lotteries, and fill the draw day/month of existing
     * ones with the same name when it isn't set. Returns how many changed.
     */
    public static function install(): int
    {
        $changed = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use (&$changed) {
            foreach (self::missing() as $data) {
                $lottery = Lottery::create($data + ['is_active' => true]);
                log_activity('lottery.created', $lottery, ['code' => $lottery->code]);
                $changed++;
            }

            $byName = collect(self::all())->keyBy(fn (array $l) => self::key($l['name']));
            foreach (Lottery::query()->whereNull('draw_day')->whereNull('draw_month')->get() as $lottery) {
                $known = $byName->get(self::key($lottery->name));
                if ($known && $known['category'] === $lottery->category) {
                    $lottery->update(['draw_day' => $known['draw_day'], 'draw_month' => $known['draw_month']]);
                    $changed++;
                }
            }
        });

        return $changed;
    }

    private static function key(string $name): string
    {
        return preg_replace('/[^a-z]/', '', strtolower($name));
    }
}
