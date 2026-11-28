<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * One line of a counter selection: a single ticket or a set (the same
 * number across several series), held together under one hold_group.
 */
final class HoldLine
{
    /**
     * @param  list<string>  $series
     * @param  list<int>  $ticketIds
     */
    public function __construct(
        public readonly string $group,
        public readonly int $drawId,
        public readonly ?int $setTypeId,
        public readonly string $setTypeName,
        public readonly string $number,
        public readonly array $series,
        public readonly array $ticketIds,
        public readonly string $unitPrice,
        public readonly CarbonImmutable $expiresAt,
    ) {}

    public function count(): int
    {
        return count($this->ticketIds);
    }

    /** Face price × tickets, as a 2-decimal string. */
    public function amount(): string
    {
        return bcmul($this->unitPrice, (string) $this->count(), 2);
    }

    public function isSet(): bool
    {
        return $this->count() > 1;
    }

    public function seriesLabel(): string
    {
        if (! $this->isSet()) {
            return $this->series[0] ?? '';
        }

        return count($this->series) > 4
            ? $this->series[0].'–'.$this->series[count($this->series) - 1].' ('.count($this->series).')'
            : implode(', ', $this->series);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'group' => $this->group,
            'set_type' => $this->setTypeName,
            'number' => $this->number,
            'series' => $this->series,
            'series_label' => $this->seriesLabel(),
            'count' => $this->count(),
            'amount' => $this->amount(),
            'expires_at' => $this->expiresAt->toIso8601String(),
            'seconds_left' => max(0, (int) now()->diffInSeconds($this->expiresAt, false)),
        ];
    }
}
