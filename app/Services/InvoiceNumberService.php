<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * LD-2026-000123: prefix, year, 6-digit running number that restarts each
 * year. Must be called inside the sale transaction; the row lock keeps
 * numbers unique and gap-free even with several counters.
 */
class InvoiceNumberService
{
    public function next(): string
    {
        $year = (int) now()->format('Y');

        DB::table('invoice_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);

        $current = (int) DB::table('invoice_sequences')->where('year', $year)->lockForUpdate()->value('last_number');
        $next = $current + 1;

        DB::table('invoice_sequences')->where('year', $year)->update(['last_number' => $next]);

        return sprintf('%s-%d-%06d', config('luckydesk.invoice_prefix', 'LD'), $year, $next);
    }
}
