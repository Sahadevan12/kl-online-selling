<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Date-range parsing shared by report screens and their export links.
 */
final class ReportFilters
{
    public function __construct(
        public readonly CarbonInterface $from,
        public readonly CarbonInterface $to,
        public readonly ?int $lotteryId = null,
    ) {}

    /** Unsold report default: draws dated in the last 30 days. */
    public static function forUnsold(?string $from, ?string $to, mixed $lotteryId = null): self
    {
        $f = rescue(fn () => $from ? Carbon::parse($from)->startOfDay() : null, null, false) ?? today()->subDays(30);
        $t = rescue(fn () => $to ? Carbon::parse($to)->endOfDay() : null, null, false) ?? today()->endOfDay();

        if ($f->gt($t)) {
            [$f, $t] = [$t->copy()->startOfDay(), $f->copy()->endOfDay()];
        }

        return new self($f, $t, filled($lotteryId) ? (int) $lotteryId : null);
    }

    public function label(): string
    {
        return $this->from->format('d M Y').' – '.$this->to->format('d M Y');
    }

    /** @return array<string, string|int> query string for export links */
    public function query(): array
    {
        return array_filter([
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'lottery' => $this->lotteryId,
        ]);
    }
}
