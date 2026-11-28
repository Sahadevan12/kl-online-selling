@php
    $shop = $receipt->shop();
    $lines = $receipt->lines();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $sale->invoice_no }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1e293b; }
        h1 { font-size: 20px; margin: 0; }
        .muted { color: #64748b; }
        .right { text-align: right; }
        .header td { vertical-align: top; }
        table { width: 100%; border-collapse: collapse; }
        .items th { background: #f1f5f9; text-align: left; font-size: 10px; text-transform: uppercase; color: #475569; padding: 7px 8px; }
        .items td { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; }
        .num { font-family: "DejaVu Sans Mono", monospace; font-size: 13px; font-weight: bold; letter-spacing: 1px; }
        .series { font-family: "DejaVu Sans Mono", monospace; font-size: 9px; color: #475569; }
        .total td { padding: 10px 8px; font-size: 14px; font-weight: bold; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 8px; background: #ede9fe; color: #5b21b6; font-size: 9px; }
        .cancelled { border: 2px solid #dc2626; color: #dc2626; padding: 8px; text-align: center; font-weight: bold; margin: 10px 0; }
        .box { background: #f8fafc; border: 1px solid #e2e8f0; padding: 10px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <h1>{{ $shop['name'] }}</h1>
                @if ($shop['agency'])<div>Authorised Kerala State Lottery Agent · Agency No. {{ $shop['agency'] }}</div>@endif
                @if ($shop['address'])<div class="muted">{{ $shop['address'] }}</div>@endif
                @if ($shop['phone'])<div class="muted">Phone: {{ $shop['phone'] }}</div>@endif
            </td>
            <td class="right" style="width: 40%">
                <div style="font-size: 16px; font-weight: bold;">RECEIPT</div>
                <div><strong>{{ $sale->invoice_no }}</strong></div>
                <div class="muted">{{ $sale->created_at->format('d M Y, h:i A') }}</div>
            </td>
        </tr>
    </table>

    @if ($sale->isCancelled())
        <div class="cancelled">CANCELLED on {{ $sale->cancelled_at?->format('d M Y, h:i A') }} — {{ $sale->cancel_reason }}</div>
    @endif

    <table style="margin: 16px 0;">
        <tr>
            <td class="box" style="width: 50%;">
                <div class="muted">Customer</div>
                <div><strong>{{ $sale->customer->name }}</strong></div>
                <div>{{ $sale->customer->formattedPhone() }}</div>
            </td>
            <td style="width: 2%;"></td>
            <td class="box">
                <div class="muted">Lottery</div>
                <div><strong>{{ $sale->draw->lottery->name }} · {{ $sale->draw->draw_number }}</strong></div>
                <div>Draw date: {{ $sale->draw->draw_date->format('d M Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Item</th>
                <th>Number</th>
                <th>Series</th>
                <th class="right">Qty × Price</th>
                <th class="right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td><span class="badge">{{ $line['set_type'] }}</span></td>
                    <td class="num">{{ $line['number'] }}</td>
                    <td class="series">{{ implode(' ', $line['series']) }}</td>
                    <td class="right">{{ $line['count'] }} × {{ inr($line['unit_price']) }}</td>
                    <td class="right">{{ inr($line['amount']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="total">
        <tr>
            <td>{{ $sale->ticketCount() }} ticket(s)</td>
            <td class="right">Total {{ inr($sale->total_amount) }}</td>
        </tr>
    </table>

    <p class="muted">Payment: {{ $receipt->paymentSummary() }} · Sold by {{ $sale->seller->name }}</p>
    <p class="muted">Tickets are sold at the printed face value.</p>
    @if ($shop['footer'])<p class="muted">{{ $shop['footer'] }}</p>@endif
</body>
</html>
