<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Support\Receipt;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    /** 80mm thermal printer view. ?print=1 opens the print dialog. */
    public function thermal(Sale $sale): View
    {
        Gate::authorize('view', $sale);

        return view('receipts.thermal', ['receipt' => new Receipt($sale), 'sale' => $sale]);
    }

    /** A4 PDF download. */
    public function pdf(Sale $sale): Response
    {
        Gate::authorize('view', $sale);

        return Pdf::loadView('receipts.a4', ['receipt' => new Receipt($sale), 'sale' => $sale])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true) // embed only the glyphs used (≈1.3 MB → tens of KB)
            ->download($sale->invoice_no.'.pdf');
    }
}
