<?php

namespace App\Support;

/**
 * Reads series + number from what a barcode/QR scanner (camera or USB gun)
 * returns for a paper ticket, e.g. "WA 123456", "WA-123456" or
 * "KR735WA123456". The series must be one the draw's lottery uses.
 *
 * The exact text printed in Kerala lottery barcodes isn't confirmed yet, so
 * this looks for "letters followed by 6 digits" and keeps the last match
 * whose letters end in a known series. resources/js/scanner.js mirrors it.
 */
final class TicketCode
{
    /**
     * @param  list<string>  $series  the draw's series, e.g. ['WA', 'WB', …]
     * @return array{series: string, number: string}|null
     */
    public static function parse(string $text, array $series): ?array
    {
        $known = array_flip(array_map('strtoupper', $series));
        $text = strtoupper($text);

        if (! preg_match_all('/([A-Z]{1,4})[\s\-\/:._]*(\d{6})(?!\d)/', $text, $matches, PREG_SET_ORDER)) {
            return null;
        }

        foreach (array_reverse($matches) as [, $letters, $number]) {
            for ($len = min(4, strlen($letters)); $len >= 1; $len--) {
                $candidate = substr($letters, -$len);
                if (isset($known[$candidate])) {
                    return ['series' => $candidate, 'number' => $number];
                }
            }
        }

        return null;
    }
}
