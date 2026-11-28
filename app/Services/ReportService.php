<?php

namespace App\Services;

use App\Enums\DrawStatus;
use App\Enums\SaleStatus;
use App\Enums\TicketStatus;
use App\Models\Draw;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Numbers for dashboards and reports. Money stays as 2-decimal strings.
 * Only completed (not cancelled) sales count as sales.
 */
class ReportService
{
    /**
     * Sales for one day, optionally for one seller.
     *
     * @return array{sales: int, tickets: int, amount: string}
     */
    public function salesSummary(CarbonInterface $from, CarbonInterface $to, ?User $seller = null): array
    {
        $sales = $this->completedSales($from, $to, $seller);

        $row = (clone $sales)->selectRaw('COUNT(*) AS sales, COALESCE(SUM(total_amount), 0) AS amount')->toBase()->first();
        $tickets = SaleItem::query()->whereIn('sale_id', (clone $sales)->select('id'))->count();

        return [
            'sales' => (int) $row->sales,
            'tickets' => $tickets,
            'amount' => number_format((float) $row->amount, 2, '.', ''),
        ];
    }

    /**
     * Stock that can still be sold right now (on-sale draws before close),
     * and tickets currently held at counters.
     *
     * @return array{available: int, available_value: string, held: int, held_value: string}
     */
    public function liveStock(): array
    {
        $sellable = Draw::query()
            ->where('status', DrawStatus::OnSale->value)
            ->where('sale_close_at', '>', now())
            ->pluck('face_price', 'id');

        $available = 0;
        $availableValue = '0.00';
        foreach ($this->statusCounts($sellable->keys()->all()) as $drawId => $c) {
            $n = $c[TicketStatus::Available->value] ?? 0;
            $available += $n;
            $availableValue = bcadd($availableValue, bcmul((string) $sellable[$drawId], (string) $n, 2), 2);
        }

        $heldByDraw = Ticket::query()->activeHold()
            ->selectRaw('draw_id, COUNT(*) AS n')->groupBy('draw_id')
            ->toBase()->pluck('n', 'draw_id');
        $prices = Draw::query()->whereIn('id', $heldByDraw->keys())->pluck('face_price', 'id');

        $heldValue = '0.00';
        foreach ($heldByDraw as $drawId => $n) {
            $heldValue = bcadd($heldValue, bcmul((string) $prices[$drawId], (string) $n, 2), 2);
        }

        return [
            'available' => $available,
            'available_value' => $availableValue,
            'held' => (int) $heldByDraw->sum(),
            'held_value' => $heldValue,
            'reserved' => Ticket::query()->activeHold()->whereNotNull('reservation_id')->count(),
        ];
    }

    /**
     * Draws still in play (draft / on sale) with counts and ₹ values per status.
     * Expired holds are counted as available.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function openDraws(): Collection
    {
        $draws = Draw::query()->open()->with('lottery:id,name,code')->orderBy('sale_close_at')->get();
        $counts = $this->statusCounts($draws->modelKeys());

        return $draws->map(fn (Draw $draw) => $this->drawRow($draw, $counts[$draw->id] ?? []));
    }

    /**
     * @param  list<int>  $drawIds
     * @return array<int, array<string, int>> draw_id => [status => count], with expired holds as available
     */
    public function statusCounts(array $drawIds): array
    {
        if ($drawIds === []) {
            return [];
        }

        $now = now()->toDateTimeString();

        $rows = Ticket::query()
            ->whereIn('draw_id', $drawIds)
            ->selectRaw(
                "draw_id, CASE WHEN status = 'held' AND hold_expires_at <= ? THEN 'available' ELSE status END AS effective_status, COUNT(*) AS n",
                [$now]
            )
            ->groupBy('draw_id', 'effective_status')
            ->toBase()
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->draw_id][$row->effective_status] = (int) $row->n;
        }

        return $counts;
    }

    /** @param  array<string, int>  $counts */
    private function drawRow(Draw $draw, array $counts): array
    {
        $price = (string) $draw->face_price;
        $row = ['draw' => $draw, 'total' => array_sum($counts)];

        foreach (TicketStatus::cases() as $status) {
            $n = $counts[$status->value] ?? 0;
            $row[$status->value] = $n;
            $row[$status->value.'_value'] = bcmul($price, (string) $n, 2);
        }
        $row['total_value'] = bcmul($price, (string) $row['total'], 2);
        $row['sold_pct'] = $row['total'] ? round($row['sold'] / $row['total'] * 100, 1) : 0.0;

        return $row;
    }

    /**
     * Completed sales per day, zero-filled.
     *
     * @return list<array{date: string, label: string, amount: float, tickets: int, sales: int}>
     */
    public function dailySales(int $days = 7, ?User $seller = null): array
    {
        $start = today()->subDays($days - 1);

        $rows = $this->completedSales($start, today()->endOfDay(), $seller)
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS sales, SUM(total_amount) AS amount')
            ->groupBy('day')
            ->toBase()->get()->keyBy('day');

        $tickets = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sale_items.sale_id', $this->completedSales($start, today()->endOfDay(), $seller)->select('id'))
            ->selectRaw('DATE(sales.created_at) AS day, COUNT(*) AS n')
            ->groupBy('day')
            ->toBase()->pluck('n', 'day');

        $out = [];
        for ($d = $start->copy(); $d->lte(today()); $d->addDay()) {
            $key = $d->toDateString();
            $out[] = [
                'date' => $key,
                'label' => $d->isToday() ? 'Today' : $d->format('D d'),
                'amount' => round((float) ($rows[$key]->amount ?? 0), 2),
                'sales' => (int) ($rows[$key]->sales ?? 0),
                'tickets' => (int) ($tickets[$key] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Sold vs unsold for the most recent draws that have stock.
     *
     * @return list<array{label: string, draw_number: string, sold: int, unsold: int, open: int, status: string}>
     */
    public function soldVsUnsold(int $limit = 8): array
    {
        $draws = Draw::query()
            ->with('lottery:id,code')
            ->whereHas('tickets')
            ->where('draw_date', '<=', today()->addDays(14))
            ->orderByDesc('draw_date')->orderByDesc('id')
            ->limit($limit)->get()->reverse()->values();

        $counts = $this->statusCounts($draws->modelKeys());

        return $draws->map(function (Draw $draw) use ($counts) {
            $c = $counts[$draw->id] ?? [];

            return [
                'label' => $draw->draw_number,
                'draw_number' => $draw->draw_number,
                'date' => $draw->draw_date->format('d M'),
                'sold' => $c['sold'] ?? 0,
                'unsold' => $c['unsold'] ?? 0,
                // Still open: not sold yet, but not unsold either.
                'open' => ($c['available'] ?? 0) + ($c['held'] ?? 0),
                'status' => $draw->status->label(),
            ];
        })->all();
    }

    /**
     * Unsold tickets grouped by draw and series, for draws in a date range.
     *
     * @return Collection<int, array{draw: Draw, series: array<string, int>, count: int, value: string}>
     */
    public function unsoldByDraw(CarbonInterface $from, CarbonInterface $to, ?int $lotteryId = null): Collection
    {
        $draws = Draw::query()
            ->with('lottery:id,name,code,series')
            ->whereBetween('draw_date', [$from->toDateString(), $to->toDateString()])
            ->when($lotteryId, fn (Builder $q) => $q->where('lottery_id', $lotteryId))
            ->whereHas('tickets', fn (Builder $q) => $q->where('status', TicketStatus::Unsold->value))
            ->orderByDesc('draw_date')
            ->get();

        $rows = Ticket::query()
            ->whereIn('draw_id', $draws->modelKeys())
            ->where('status', TicketStatus::Unsold->value)
            ->selectRaw('draw_id, series, COUNT(*) AS n')
            ->groupBy('draw_id', 'series')
            ->toBase()->get()
            ->groupBy('draw_id');

        return $draws->map(function (Draw $draw) use ($rows) {
            $bySeries = [];
            foreach ($rows[$draw->id] ?? [] as $row) {
                $bySeries[$row->series] = (int) $row->n;
            }
            // Keep the lottery's printed series order.
            $ordered = [];
            foreach ($draw->series() as $s) {
                if (isset($bySeries[$s])) {
                    $ordered[$s] = $bySeries[$s];
                }
            }
            $count = array_sum($ordered);

            return [
                'draw' => $draw,
                'series' => $ordered,
                'count' => $count,
                'value' => bcmul((string) $draw->face_price, (string) $count, 2),
            ];
        })->values();
    }

    /**
     * Per-staff sales in a date range: every active user, plus anyone
     * inactive who sold in the range.
     *
     * @return Collection<int, array{user: User, sales: int, tickets: int, amount: string, cancelled: int, share: float}>
     */
    public function staffPerformance(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay();

        $sales = Sale::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw(
                'sold_by,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS sales,
                 SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END) AS amount,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS cancelled',
                [SaleStatus::Completed->value, SaleStatus::Completed->value, SaleStatus::Cancelled->value]
            )
            ->groupBy('sold_by')
            ->toBase()->get()->keyBy('sold_by');

        $tickets = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', SaleStatus::Completed->value)
            ->whereBetween('sales.created_at', [$from, $to])
            ->selectRaw('sales.sold_by, COUNT(*) AS n')
            ->groupBy('sales.sold_by')
            ->toBase()->pluck('n', 'sold_by');

        $users = User::query()
            ->where(fn (Builder $q) => $q->where('is_active', true)->orWhereIn('id', $sales->keys()))
            ->with('roles:id,name')
            ->orderBy('name')
            ->get();

        $grand = (float) $sales->sum('amount');

        return $users->map(function (User $user) use ($sales, $tickets, $grand) {
            $row = $sales[$user->id] ?? null;
            $amount = (float) ($row->amount ?? 0);

            return [
                'user' => $user,
                'sales' => (int) ($row->sales ?? 0),
                'tickets' => (int) ($tickets[$user->id] ?? 0),
                'amount' => number_format($amount, 2, '.', ''),
                'cancelled' => (int) ($row->cancelled ?? 0),
                'share' => $grand > 0 ? round($amount / $grand * 100, 1) : 0.0,
            ];
        })->sortByDesc(fn ($r) => (float) $r['amount'])->values();
    }

    private function completedSales(CarbonInterface $from, CarbonInterface $to, ?User $seller = null): Builder
    {
        return Sale::query()
            ->where('status', SaleStatus::Completed->value)
            ->whereBetween('created_at', [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()])
            ->when($seller, fn (Builder $q) => $q->where('sold_by', $seller->id));
    }

    /** Convenience for "today". */
    public function today(?User $seller = null): array
    {
        return $this->salesSummary(today(), today(), $seller);
    }

    /** Count of unsold tickets and value for draws closed in the last N days (dashboard teaser). */
    public function recentUnsold(int $days = 14): Collection
    {
        return $this->unsoldByDraw(today()->subDays($days), today()->addDays(60))->take(5);
    }
}
