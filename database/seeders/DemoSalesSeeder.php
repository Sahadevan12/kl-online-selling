<?php

namespace Database\Seeders;

use App\Enums\DrawStatus;
use App\Enums\StockEntryMethod;
use App\Exceptions\BusinessRuleException;
use App\Models\Draw;
use App\Models\Lottery;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SetType;
use App\Models\Ticket;
use App\Models\User;
use App\Payments\CashPayment;
use App\Services\SaleService;
use App\Services\StockImportService;
use App\Services\TicketHoldService;
use App\Services\UnsoldService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Demo history for dashboards and reports: two past draws sold over the
 * last week through the real hold + sale services (then backdated),
 * closed so their leftovers become UNSOLD, plus a few sales today.
 */
class DemoSalesSeeder extends Seeder
{
    private SetType $single;

    private SetType $half;

    private SetType $full;

    /** @var list<User> */
    private array $sellers;

    public function run(TicketHoldService $holds, SaleService $sales, UnsoldService $unsold, StockImportService $stock): void
    {
        if (Sale::query()->exists()) {
            $this->command?->info('Sales already exist; skipping demo sales.');

            return;
        }

        mt_srand(42);
        fake()->seed(42);

        $owner = User::where('email', 'owner@luckydesk.test')->firstOrFail();
        $this->sellers = [
            User::where('email', 'anu@luckydesk.test')->firstOrFail(),
            User::where('email', 'biju@luckydesk.test')->firstOrFail(),
            User::where('email', 'anu@luckydesk.test')->firstOrFail(),
            $owner,
        ];
        $this->single = SetType::where('name', 'Single')->firstOrFail();
        $this->half = SetType::where('name', 'Half set')->firstOrFail();
        $this->full = SetType::where('name', 'Full set')->firstOrFail();

        $past = [
            [Lottery::where('code', 'W')->firstOrFail(), 'W-811', today()->previous(Carbon::MONDAY)],
            [Lottery::where('code', 'KR')->firstOrFail(), 'KR-734', today()->previous(Carbon::SATURDAY)],
        ];

        usort($past, fn ($a, $b) => $a[2] <=> $b[2]);

        foreach ($past as [$lottery, $number, $drawDate]) {
            // Open the draw "back then" so the normal services accept stock and sales.
            $draw = Draw::create([
                'lottery_id' => $lottery->id,
                'draw_number' => $number,
                'draw_date' => $drawDate->toDateString(),
                'sale_close_at' => now()->addHour(),
                'face_price' => $lottery->face_price,
                'status' => DrawStatus::OnSale,
            ]);

            $this->stockDraw($stock, $owner, $draw, 300);

            for ($day = $drawDate->copy()->subDays(4); $day->lte($drawDate) && $day->lt(today()); $day->addDay()) {
                $count = mt_rand(4, 8);
                for ($i = 0; $i < $count; $i++) {
                    $hour = $day->isSameDay($drawDate) ? mt_rand(8, 12) : mt_rand(9, 19);
                    $this->sell($holds, $sales, $draw, $day->copy()->setTime($hour, mt_rand(0, 59)));
                }
            }

            // Sales closed at 1 PM on the draw day; leftovers become UNSOLD.
            $draw->update(['sale_close_at' => $drawDate->copy()->setTime(13, 0)]);
            $unsold->closeDraw($draw, null, 'scheduler');
        }

        // A few sales today on the upcoming draws, and one cancellation.
        $todayDraws = Draw::query()->where('status', DrawStatus::OnSale->value)->where('sale_close_at', '>', now())
            ->whereIn('draw_number', ['W-812', 'KR-735'])->with('lottery.setSeries')->get();
        $last = null;
        foreach ($todayDraws as $draw) {
            for ($i = 0; $i < 3; $i++) {
                $at = now()->subMinutes(mt_rand(5, 240));
                $last = $this->sell($holds, $sales, $draw, $at->isToday() ? $at : today()->setTime(0, 5)) ?? $last;
            }
        }

        if ($last) {
            $sales->cancel($last, $owner, 'Customer changed mind (demo)');
        }
    }

    private function stockDraw(StockImportService $stock, User $owner, Draw $draw, int $count): void
    {
        $numbers = [];
        while (count($numbers) < $count) {
            $numbers[str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT)] = true;
        }
        $numbers = array_map('strval', array_keys($numbers));

        $stock->commit($stock->previewSets($draw, $this->full, array_splice($numbers, 0, 10)), $owner);   // 120
        $stock->commit($stock->previewSets($draw, $this->half, array_splice($numbers, 0, 10)), $owner);   // 60

        $series = $draw->series();
        $rows = array_map(fn ($n) => ['row' => null, 'series' => $series[mt_rand(0, count($series) - 1)], 'number' => $n], array_slice($numbers, 0, 120));
        $stock->commit($stock->validateRows($draw, $rows, StockEntryMethod::Seed), $owner);
    }

    /** One counter sale through the real services, then backdated to $at. */
    private function sell(TicketHoldService $holds, SaleService $sales, Draw $draw, Carbon $at): ?Sale
    {
        $seller = $this->sellers[mt_rand(0, count($this->sellers) - 1)];
        $roll = mt_rand(1, 100);

        try {
            if ($roll <= 12) {
                $this->holdAnySet($holds, $seller, $draw, $this->full);
            } elseif ($roll <= 35) {
                $this->holdAnySet($holds, $seller, $draw, $this->half);
            } else {
                $tickets = Ticket::query()->where('draw_id', $draw->id)->sellable()->inRandomOrder()->limit(mt_rand(1, 4))->get();
                foreach ($tickets as $ticket) {
                    $holds->holdSingle($seller, $draw, $ticket, $this->single);
                }
            }

            if ($holds->linesFor($seller)->isEmpty()) {
                return null;
            }

            $total = TicketHoldService::total($holds->linesFor($seller));
            $sale = $sales->completeSale($seller, [
                'phone' => (string) mt_rand(6, 9).str_pad((string) mt_rand(0, 999999999), 9, '0', STR_PAD_LEFT),
                'name' => fake('en_IN')->name(),
            ], app(CashPayment::class), ['cashReceived' => (string) (ceil(((float) $total) / 100) * 100)]);
        } catch (BusinessRuleException) {
            $holds->releaseAll($seller);

            return null;
        }

        Sale::whereKey($sale->id)->update(['created_at' => $at, 'updated_at' => $at, 'paid_at' => $at]);
        SaleItem::where('sale_id', $sale->id)->update(['created_at' => $at, 'updated_at' => $at]);
        Payment::where('sale_id', $sale->id)->update(['created_at' => $at, 'updated_at' => $at]);

        return $sale->fresh();
    }

    private function holdAnySet(TicketHoldService $holds, User $seller, Draw $draw, SetType $type): void
    {
        $first = $type->seriesFor($draw->lottery)[0];
        $candidates = Ticket::query()->where('draw_id', $draw->id)->where('series', $first)->sellable()->inRandomOrder()->limit(25)->pluck('number');

        foreach ($candidates as $number) {
            try {
                $holds->holdSet($seller, $draw, $type, $number);

                return;
            } catch (BusinessRuleException) {
                // Not a complete set; try the next number.
            }
        }
    }
}
