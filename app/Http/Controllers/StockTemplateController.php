<?php

namespace App\Http\Controllers;

use App\Exports\StockTemplateExport;
use App\Models\Draw;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StockTemplateController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $draw = $request->integer('draw') ? Draw::with('lottery')->find($request->integer('draw')) : null;
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        $name = 'luckydesk-stock-template'.($draw ? '-'.$draw->draw_number : '').'.'.$format;

        return Excel::download(new StockTemplateExport($draw), $name, $format === 'csv' ? ExcelType::CSV : ExcelType::XLSX);
    }
}
