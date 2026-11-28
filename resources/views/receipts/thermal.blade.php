@php
    $shop = $receipt->shop();
    $lines = $receipt->lines();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $sale->invoice_no }}</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #fff; color: #000; }
        body { width: 80mm; padding: 4mm 4mm 8mm; font: 12px/1.35 "Courier New", ui-monospace, monospace; }
        .c { text-align: center; }
        .r { text-align: right; }
        .b { font-weight: 700; }
        .big { font-size: 16px; }
        .muted { color: #333; font-size: 11px; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .num { font-size: 15px; font-weight: 700; letter-spacing: 1px; }
        .cancel { border: 2px solid #000; padding: 4px; margin: 6px 0; font-weight: 700; text-align: center; }
        .toolbar { position: fixed; top: 8px; right: 8px; }
        .toolbar button { font: 13px sans-serif; padding: 6px 12px; }
        @media print { .toolbar { display: none; } }
        @media screen { body { margin: 16px auto; box-shadow: 0 0 0 1px #ddd; } }
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Print</button></div>

    <div class="c b big">{{ $shop['name'] }}</div>
    @if ($shop['agency'])<div class="c">Agency No. {{ $shop['agency'] }}</div>@endif
    @if ($shop['address'])<div class="c muted">{{ $shop['address'] }}</div>@endif
    @if ($shop['phone'])<div class="c muted">Ph: {{ $shop['phone'] }}</div>@endif
    <hr>

    @if ($sale->isCancelled())
        <div class="cancel">*** CANCELLED ***</div>
    @endif

    <table>
        <tr><td>Bill</td><td class="r b">{{ $sale->invoice_no }}</td></tr>
        <tr><td>Date</td><td class="r">{{ $sale->created_at->format('d-m-Y h:i A') }}</td></tr>
        <tr><td>Lottery</td><td class="r">{{ $sale->draw->lottery->name }}</td></tr>
        <tr><td>Draw</td><td class="r">{{ $sale->draw->draw_number }} · {{ $sale->draw->draw_date->format('d-m-Y') }}</td></tr>
        <tr><td>Customer</td><td class="r">{{ $sale->customer->name }}</td></tr>
        <tr><td>Mobile</td><td class="r">{{ $sale->customer->phone }}</td></tr>
    </table>
    <hr>

    @foreach ($lines as $line)
        <table>
            <tr>
                <td class="num">{{ $line['number'] }}</td>
                <td class="r b">{{ inr($line['amount']) }}</td>
            </tr>
            <tr>
                <td colspan="2" class="muted">
                    {{ $line['set_type'] }} · {{ $line['count'] }} × {{ inr($line['unit_price'], true, 0) }}<br>
                    {{ implode(' ', $line['series']) }}
                </td>
            </tr>
        </table>
        @unless ($loop->last)<div style="height:4px"></div>@endunless
    @endforeach
    <hr>

    <table>
        <tr><td>Tickets</td><td class="r">{{ $sale->ticketCount() }}</td></tr>
        <tr><td class="b big">TOTAL</td><td class="r b big">{{ inr($sale->total_amount) }}</td></tr>
    </table>
    <div class="muted">{{ $receipt->paymentSummary() }}</div>
    <div class="muted">Sold by {{ $sale->seller->name }}</div>
    <hr>

    @if ($shop['footer'])<div class="c muted">{{ $shop['footer'] }}</div>@endif
    <div class="c muted" style="margin-top:4px">Thank you · Good luck!</div>

    @if (request()->boolean('print'))
        <script>window.addEventListener('load', () => setTimeout(() => window.print(), 200));</script>
    @endif
</body>
</html>
