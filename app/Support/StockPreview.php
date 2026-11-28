<?php

namespace App\Support;

use App\Enums\StockEntryMethod;

/**
 * Result of validating a stock entry before it is saved. Plain arrays only,
 * so it can be cached between the "Preview" and "Confirm" clicks.
 */
final class StockPreview
{
    /**
     * @param  list<array{series: string, number: string}>  $valid
     * @param  list<array{row: ?int, series: string, number: string, reason: string}>  $errors
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly int $drawId,
        public readonly StockEntryMethod $method,
        public readonly array $valid = [],
        public readonly array $errors = [],
        public readonly array $warnings = [],
        public readonly ?string $blockingError = null,
        public readonly array $meta = [],
    ) {}

    public static function blocked(int $drawId, StockEntryMethod $method, string $message, array $meta = []): self
    {
        return new self($drawId, $method, blockingError: $message, meta: $meta);
    }

    public function canCommit(): bool
    {
        return $this->blockingError === null && $this->valid !== [];
    }

    public function validCount(): int
    {
        return count($this->valid);
    }

    /**
     * Small, UI-friendly version for Livewire state (never the full row list).
     *
     * @return array<string, mixed>
     */
    public function summary(int $maxErrors = 100, int $maxSample = 24): array
    {
        $bySeries = [];
        foreach ($this->valid as $row) {
            $bySeries[$row['series']] = ($bySeries[$row['series']] ?? 0) + 1;
        }
        ksort($bySeries);

        $reasons = [];
        foreach ($this->errors as $error) {
            $reasons[$error['reason']] = ($reasons[$error['reason']] ?? 0) + 1;
        }

        return [
            'method' => $this->method->value,
            'valid_count' => $this->validCount(),
            'error_count' => count($this->errors),
            'by_series' => $bySeries,
            'reasons' => $reasons,
            'errors' => array_slice($this->errors, 0, $maxErrors),
            'sample' => array_slice($this->valid, 0, $maxSample),
            'warnings' => $this->warnings,
            'blocking_error' => $this->blockingError,
        ];
    }
}
