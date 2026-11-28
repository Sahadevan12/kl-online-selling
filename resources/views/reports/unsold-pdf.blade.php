<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Unsold stock</title>
    <style>
        @page { margin: 16mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 17px; margin: 0; }
        .muted { color: #64748b; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        .draw { margin-top: 14px; page-break-inside: avoid; }
        .draw-head td { background: #f1f5f9; padding: 6px 8px; font-weight: bold; }
        .rows td { padding: 4px 8px; border-bottom: 1px solid #e2e8f0; }
        .mono { font-family: "DejaVu Sans Mono", monospace; }
        .totals { margin-top: 18px; }
        .totals td { padding: 8px; font-size: 13px; font-weight: bold; border-top: 2px solid #1e293b; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td>
                <h1>Unsold stock</h1>
                <div>{{ setting('shop_name') }}@if (setting('agency_number')) · Agency No. {{ setting('agency_number') }}@endif</div>
            </td>
            <td class="right muted">
                Draws dated {{ $filters->label() }}<br>
                Generated {{ now()->format('d M Y, h:i A') }}
            </td>
        </tr>
    </table>

    @forelse ($groups as $g)
        @php $draw = $g['draw']; @endphp
        <table class="draw">
            <tr class="draw-head">
                <td>{{ $draw->draw_number }} · {{ $draw->lottery->name }} · draw {{ $draw->draw_date->format('d M Y') }} · {{ inr($draw->face_price) }} each</td>
                <td class="right">{{ number_format($g['count']) }} tickets · {{ inr($g['value']) }}</td>
            </tr>
        </table>
        <table class="rows">
            @foreach ($g['series'] as $series => $n)
                <tr>
                    <td class="mono" style="width: 30%">{{ $series }}</td>
                    <td class="right" style="width: 30%">{{ number_format($n) }}</td>
                    <td class="right">{{ inr(bcmul((string) $draw->face_price, (string) $n, 2)) }}</td>
                </tr>
            @endforeach
        </table>
    @empty
        <p class="muted" style="margin-top: 20px">No unsold tickets for draws in this period.</p>
    @endforelse

    <table class="totals">
        <tr>
            <td>Total unsold</td>
            <td class="right">{{ number_format($totalCount) }} tickets · {{ inr($totalValue) }}</td>
        </tr>
    </table>
</body>
</html>
