<?php

namespace App\Http\Controllers;

use App\Exports\UnsoldExport;
use App\Services\ReportService;
use App\Support\ReportFilters;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Excel / PDF downloads for the Unsold report (route middleware: reports.view). */
class UnsoldExportController extends Controller
{
    public function excel(Request $request, ReportService $reports): BinaryFileResponse
    {
        [$filters, $groups] = $this->data($request, $reports);
        log_activity('report.unsold_exported', null, ['format' => 'xlsx'] + $filters->query());

        return Excel::download(new UnsoldExport($groups, $filters), $this->filename($filters, 'xlsx'));
    }

    public function pdf(Request $request, ReportService $reports): Response
    {
        [$filters, $groups] = $this->data($request, $reports);
        log_activity('report.unsold_exported', null, ['format' => 'pdf'] + $filters->query());

        return Pdf::loadView('reports.unsold-pdf', [
            'filters' => $filters,
            'groups' => $groups,
            'totalCount' => $groups->sum('count'),
            'totalValue' => $groups->reduce(fn (string $sum, array $g) => bcadd($sum, $g['value'], 2), '0.00'),
        ])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->download($this->filename($filters, 'pdf'));
    }

    private function data(Request $request, ReportService $reports): array
    {
        $filters = ReportFilters::forUnsold($request->query('from'), $request->query('to'), $request->query('lottery'));

        return [$filters, $reports->unsoldByDraw($filters->from, $filters->to, $filters->lotteryId)];
    }

    private function filename(ReportFilters $filters, string $ext): string
    {
        return "unsold-{$filters->from->format('Ymd')}-{$filters->to->format('Ymd')}.{$ext}";
    }
}
