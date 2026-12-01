<?php

namespace Database\Seeders;

use App\Enums\DrawStatus;
use App\Enums\LotteryCategory;
use App\Enums\StockEntryMethod;
use App\Models\Draw;
use App\Models\Lottery;
use App\Models\SetType;
use App\Models\User;
use App\Services\StockImportService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Demo lotteries, upcoming draws and about 2,000 tickets, including full
 * and half sets. Stock goes through StockImportService, the same path the
 * owner's screens use.
 */
class LotterySeeder extends Seeder
{
    public function run(StockImportService $stock): void
    {
        $owner = User::where('email', 'owner@luckydesk.test')->firstOrFail();

        $winWin = Lottery::updateOrCreate(['code' => 'W'], [
            'name' => 'Win-Win',
            'category' => LotteryCategory::Weekly,
            'face_price' => 50,
            'first_prize' => '₹75 Lakh',
            'series' => Lottery::suggestSeries('W', 12),   // WA … WM
            'is_active' => true,
        ]);

        $karunya = Lottery::updateOrCreate(['code' => 'KR'], [
            'name' => 'Karunya',
            'category' => LotteryCategory::Weekly,
            'face_price' => 50,
            'first_prize' => '₹1 Crore',
            'series' => Lottery::suggestSeries('K', 12),   // KA … KM
            'is_active' => true,
        ]);

        $bumper = Lottery::updateOrCreate(['code' => 'BR'], [
            'name' => 'Christmas New Year Bumper',
            'category' => LotteryCategory::Bumper,
            'face_price' => 400,
            'first_prize' => '₹20 Crore',
            'series' => Lottery::suggestSeries('X', 10),   // XA … XK
            'is_active' => true,
        ]);

        $nextMonday = Carbon::now()->next(Carbon::MONDAY);
        $nextSaturday = Carbon::now()->next(Carbon::SATURDAY);

        $draws = [
            [$winWin, 'W-812', $nextMonday],
            [$winWin, 'W-813', $nextMonday->copy()->addWeek()],
            [$karunya, 'KR-735', $nextSaturday],
            [$karunya, 'KR-736', $nextSaturday->copy()->addWeek()],
            [$bumper, 'BR-106', Carbon::now()->addWeeks(6)->next(Carbon::SATURDAY)],
        ];

        $full = SetType::where('name', 'Full set')->firstOrFail();
        $half = SetType::where('name', 'Half set')->firstOrFail();
        $bumperSet = SetType::where('name', 'Bumper set')->firstOrFail();

        foreach ($draws as $i => [$lottery, $number, $date]) {
            $draw = Draw::updateOrCreate(['draw_number' => $number], [
                'lottery_id' => $lottery->id,
                'draw_date' => $date->toDateString(),
                'sale_close_at' => $date->copy()->setTime(13, 0),
                'face_price' => $lottery->face_price,
                'status' => DrawStatus::OnSale,
            ]);

            if ($draw->tickets()->exists()) {
                continue; // already seeded
            }

            mt_srand(1000 + $i);
            $numbers = $this->uniqueNumbers(400);

            if ($lottery->category === LotteryCategory::Weekly) {
                $this->add($stock, $owner, $stock->previewSets($draw, $full, array_splice($numbers, 0, 15)));   // 15 × 12 = 180
                $this->add($stock, $owner, $stock->previewSets($draw, $half, array_splice($numbers, 0, 20)));   // 20 × 6 = 120
                $singles = 100;
            } else {
                $this->add($stock, $owner, $stock->previewSets($draw, $bumperSet, array_splice($numbers, 0, 20))); // 20 × 10 = 200
                $singles = 200;
            }

            $series = $draw->series();
            $rows = [];
            foreach (array_slice($numbers, 0, $singles) as $n) {
                $rows[] = ['row' => null, 'series' => $series[mt_rand(0, count($series) - 1)], 'number' => $n];
            }
            $this->add($stock, $owner, $stock->validateRows($draw, $rows, StockEntryMethod::Seed));
        }
    }

    private function add(StockImportService $stock, User $owner, $preview): void
    {
        if ($preview->blockingError) {
            $this->command?->warn($preview->blockingError);

            return;
        }

        $stock->commit($preview, $owner);
    }

    /** @return list<string> */
    private function uniqueNumbers(int $count): array
    {
        $numbers = [];
        while (count($numbers) < $count) {
            $numbers[str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT)] = true;
        }

        return array_map('strval', array_keys($numbers));
    }
}
