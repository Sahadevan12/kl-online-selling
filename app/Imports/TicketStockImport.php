<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * Reads the stock upload sheet: heading row "series, number".
 * The string binder keeps CSV values like 012345 intact. Numeric .xlsx
 * cells are padded back to 6 digits in StockImportService::previewImport().
 */
class TicketStockImport extends StringValueBinder implements WithCalculatedFormulas, WithCustomValueBinder, WithHeadingRow {}
