<?php

namespace App\Services;

use App\Enums\StockEntryMethod;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Imports\TicketStockImport;
use App\Models\Draw;
use App\Models\SetType;
use App\Models\StockBatch;
use App\Models\Ticket;
use App\Models\User;
use App\Support\StockPreview;
use App\Support\TicketCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Adds paper-ticket stock to a draw in three ways (range, set, file import).
 * Every entry is previewed first; commit() re-checks inside a transaction.
 */
class StockImportService
{
    /** Safety cap for a single entry. */
    public const MAX_ROWS = 20000;

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * Range entry: every number from..to in each selected series.
     *
     * @param  list<string>  $series
     */
    public function previewRange(Draw $draw, array $series, string $from, string $to): StockPreview
    {
        $method = StockEntryMethod::Range;
        $from = trim($from);
        $to = trim($to);
        $meta = ['series' => array_values($series), 'from' => $from, 'to' => $to];

        if (! preg_match('/^\d{6}$/', $from) || ! preg_match('/^\d{6}$/', $to)) {
            return StockPreview::blocked($draw->id, $method, 'From and To must both be 6-digit numbers.', $meta);
        }

        if ((int) $to < (int) $from) {
            return StockPreview::blocked($draw->id, $method, '"To" number must be the same as or after the "From" number.', $meta);
        }

        if ($series === []) {
            return StockPreview::blocked($draw->id, $method, 'Select at least one series.', $meta);
        }

        $total = ((int) $to - (int) $from + 1) * count($series);
        if ($total > self::MAX_ROWS) {
            return StockPreview::blocked($draw->id, $method, 'That range is '.number_format($total).' tickets. Enter at most '.number_format(self::MAX_ROWS).' at a time.', $meta);
        }

        $rows = [];
        foreach ($series as $s) {
            for ($n = (int) $from; $n <= (int) $to; $n++) {
                $rows[] = ['row' => null, 'series' => $s, 'number' => str_pad((string) $n, 6, '0', STR_PAD_LEFT)];
            }
        }

        return $this->validateRows($draw, $rows, $method, meta: $meta);
    }

    /**
     * Set entry: each number in every series the set type covers.
     *
     * @param  list<string>|string  $numbers  list or free text (comma / space / newline separated)
     */
    public function previewSets(Draw $draw, SetType $setType, array|string $numbers): StockPreview
    {
        $method = StockEntryMethod::Set;
        $draw->loadMissing('lottery.setSeries');

        if (is_string($numbers)) {
            $numbers = preg_split('/[\s,;]+/', $numbers, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        $meta = ['set_type_id' => $setType->id, 'set_type' => $setType->name, 'numbers' => count($numbers)];

        if (! $setType->appliesTo($draw->lottery->category)) {
            return StockPreview::blocked($draw->id, $method, "{$setType->name} can't be used with {$draw->lottery->category->label()} lotteries.", $meta);
        }

        $series = $setType->seriesFor($draw->lottery);
        if ($series === []) {
            return StockPreview::blocked($draw->id, $method, "{$setType->name} is a single ticket. Use range entry for singles, or pick a set type.", $meta);
        }

        if ($numbers === []) {
            return StockPreview::blocked($draw->id, $method, 'Enter at least one 6-digit number.', $meta);
        }

        if (count($numbers) * count($series) > self::MAX_ROWS) {
            return StockPreview::blocked($draw->id, $method, 'Too many tickets in one entry. Enter at most '.number_format(self::MAX_ROWS).' at a time.', $meta);
        }

        $rows = [];
        foreach ($numbers as $number) {
            foreach ($series as $s) {
                $rows[] = ['row' => null, 'series' => $s, 'number' => trim((string) $number)];
            }
        }

        return $this->validateRows($draw, $rows, $method, meta: $meta + ['series' => $series]);
    }

    /**
     * Scanned tickets (camera or barcode gun): one code per ticket.
     *
     * @param  list<string>  $codes  raw scanner text or "SERIES NUMBER"
     */
    public function previewScan(Draw $draw, array $codes, StockEntryMethod $method = StockEntryMethod::Scan): StockPreview
    {
        $codes = array_values(array_filter(array_map(fn ($c) => trim((string) $c), $codes), fn ($c) => $c !== ''));

        if ($codes === []) {
            return StockPreview::blocked($draw->id, $method, $method === StockEntryMethod::Scan ? 'Scan at least one ticket.' : 'Add at least one ticket.');
        }

        $series = $draw->series();
        $rows = array_map(function (string $code) use ($series) {
            $parsed = TicketCode::parse($code, $series);

            // Unreadable codes still show up in the preview with a reason.
            return $parsed
                ? ['row' => null, 'series' => $parsed['series'], 'number' => $parsed['number']]
                : ['row' => null, 'series' => '', 'number' => mb_substr($code, 0, 20)];
        }, $codes);

        return $this->validateRows($draw, $rows, $method, meta: ['scanned' => count($codes)]);
    }

    /**
     * Excel / CSV import with columns "series" and "number".
     */
    public function previewImport(Draw $draw, string $path, string $extension): StockPreview
    {
        $method = StockEntryMethod::Import;
        $extension = strtolower($extension);
        $readerType = match ($extension) {
            'csv', 'txt' => ExcelType::CSV,
            'xls' => ExcelType::XLS,
            default => ExcelType::XLSX,
        };

        try {
            $sheets = Excel::toArray(new TicketStockImport, $path, null, $readerType);
        } catch (Throwable $e) {
            report($e);

            return StockPreview::blocked($draw->id, $method, 'Could not read the file. Upload the template as .xlsx or .csv.');
        }

        $sheet = $sheets[0] ?? [];
        if ($sheet === []) {
            return StockPreview::blocked($draw->id, $method, 'The file has no rows.');
        }

        $first = array_change_key_case((array) $sheet[0]);
        if (! array_key_exists('series', $first) || ! array_key_exists('number', $first)) {
            return StockPreview::blocked($draw->id, $method, 'The first row must be the headings: series, number. Download the template to see the format.');
        }

        $rows = [];
        $padded = [];
        foreach ($sheet as $index => $line) {
            $line = array_change_key_case((array) $line);
            $rowNumber = $index + 2; // +1 for heading, +1 for 1-based rows
            $number = $line['number'];

            if (is_float($number) && floor($number) === $number) {
                $number = (int) $number;
            }
            $number = trim((string) ($number ?? ''));

            // Excel drops leading zeros (012345 → 12345) whenever a number
            // column isn't formatted as text, in .xlsx and in CSVs it saves.
            if (preg_match('/^\d{1,5}$/', $number)) {
                $padded[] = "row {$rowNumber}: {$number} → ".str_pad($number, 6, '0', STR_PAD_LEFT);
                $number = str_pad($number, 6, '0', STR_PAD_LEFT);
            }

            $rows[] = [
                'row' => $rowNumber,
                'series' => (string) ($line['series'] ?? ''),
                'number' => $number,
            ];
        }

        $warnings = $padded
            ? [count($padded).' number(s) had fewer than 6 digits (Excel usually drops leading zeros) and were padded with zeros: '
                .implode('; ', array_slice($padded, 0, 10)).(count($padded) > 10 ? '; …' : '').'. Check these against the paper tickets.']
            : [];

        return $this->validateRows($draw, $rows, $method, $warnings, ['rows' => count($rows)]);
    }

    /**
     * Shared validation: closed draw, unknown series, digit count,
     * repeats within the entry and tickets already in stock.
     *
     * @param  list<array{row: ?int, series: string, number: string}>  $rows
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $meta
     */
    public function validateRows(Draw $draw, array $rows, StockEntryMethod $method, array $warnings = [], array $meta = []): StockPreview
    {
        $draw->loadMissing('lottery');

        if (! $draw->acceptsStock()) {
            return StockPreview::blocked($draw->id, $method, "Draw {$draw->draw_number} is closed for stock changes (sale closed {$draw->sale_close_at->format('d M Y, h:i A')}).", $meta);
        }

        if (count($rows) > self::MAX_ROWS) {
            return StockPreview::blocked($draw->id, $method, 'Too many rows. Enter at most '.number_format(self::MAX_ROWS).' tickets at a time.', $meta);
        }

        $known = array_flip($draw->series());
        $seen = [];
        $candidates = [];
        $errors = [];

        foreach ($rows as $row) {
            $series = strtoupper(trim($row['series']));
            $number = preg_replace('/\s+/', '', $row['number']);

            if ($series === '' && $number === '') {
                continue; // blank spreadsheet line
            }

            $error = null;
            if (! isset($known[$series])) {
                $error = $series === '' ? 'Series missing' : 'Unknown series for this lottery';
            } elseif (! preg_match('/^\d{6}$/', $number)) {
                $error = 'Number must be exactly 6 digits';
            } elseif (isset($seen[$series.'|'.$number])) {
                $error = 'Repeated in this entry';
            }

            if ($error) {
                $errors[] = ['row' => $row['row'], 'series' => $series, 'number' => $number, 'reason' => $error];

                continue;
            }

            $seen[$series.'|'.$number] = true;
            $candidates[] = ['row' => $row['row'], 'series' => $series, 'number' => $number];
        }

        $existing = $this->existingKeys($draw, array_column($candidates, 'number'));

        $valid = [];
        foreach ($candidates as $candidate) {
            if (isset($existing[$candidate['series'].'|'.$candidate['number']])) {
                $errors[] = $candidate + ['reason' => 'Already in stock'];
            } else {
                $valid[] = ['series' => $candidate['series'], 'number' => $candidate['number']];
            }
        }

        return new StockPreview($draw->id, $method, $valid, $errors, $warnings, null, $meta);
    }

    /**
     * Save the valid rows of a preview. Re-checks the draw under a row lock;
     * the UNIQUE(draw_id, series, number) index ignores any duplicate that
     * slipped in since the preview.
     */
    public function commit(StockPreview $preview, User $user): StockBatch
    {
        if (! $preview->canCommit()) {
            throw new BusinessRuleException($preview->blockingError ?? 'Nothing to add.');
        }

        return DB::transaction(function () use ($preview, $user) {
            $draw = Draw::query()->whereKey($preview->drawId)->lockForUpdate()->firstOrFail();

            if (! $draw->acceptsStock()) {
                throw new BusinessRuleException("Draw {$draw->draw_number} is closed for stock changes.");
            }

            $batch = StockBatch::create([
                'draw_id' => $draw->id,
                'user_id' => $user->id,
                'method' => $preview->method,
                'ticket_count' => 0,
                'meta' => $preview->meta ?: null,
            ]);

            $now = now();
            $inserted = 0;

            foreach (array_chunk($preview->valid, 1000) as $chunk) {
                $inserted += Ticket::query()->insertOrIgnore(array_map(fn (array $row) => [
                    'draw_id' => $draw->id,
                    'series' => $row['series'],
                    'number' => $row['number'],
                    'status' => TicketStatus::Available->value,
                    'stock_batch_id' => $batch->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }

            $batch->update(['ticket_count' => $inserted]);

            $this->logger->log('stock.added', $draw, [
                'batch_id' => $batch->id,
                'method' => $preview->method->value,
                'tickets' => $inserted,
                'skipped' => $preview->validCount() - $inserted,
            ] + $preview->meta, $user);

            return $batch;
        });
    }

    /** Keep a preview between the Preview and Confirm clicks (30 min). */
    public function remember(StockPreview $preview, User $user): string
    {
        $token = (string) Str::uuid();
        Cache::put($this->cacheKey($user, $token), $preview, now()->addMinutes(30));

        return $token;
    }

    public function recall(string $token, User $user): ?StockPreview
    {
        $preview = Cache::get($this->cacheKey($user, $token));

        return $preview instanceof StockPreview ? $preview : null;
    }

    public function forget(string $token, User $user): void
    {
        Cache::forget($this->cacheKey($user, $token));
    }

    private function cacheKey(User $user, string $token): string
    {
        return "stock-preview:{$user->id}:{$token}";
    }

    /**
     * @param  list<string>  $numbers
     * @return array<string, true> "SERIES|NUMBER" keys already stocked for the draw
     */
    private function existingKeys(Draw $draw, array $numbers): array
    {
        $keys = [];

        foreach (array_chunk(array_values(array_unique($numbers)), 1000) as $chunk) {
            Ticket::query()
                ->where('draw_id', $draw->id)
                ->whereIn('number', $chunk)
                ->get(['series', 'number'])
                ->each(function (Ticket $ticket) use (&$keys) {
                    $keys[$ticket->series.'|'.$ticket->number] = true;
                });
        }

        return $keys;
    }
}
