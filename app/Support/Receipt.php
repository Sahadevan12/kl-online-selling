<?php

namespace App\Support;

use App\Enums\PaymentMethodType;
use App\Models\Sale;
use Illuminate\Support\Collection;

/**
 * Everything the receipt views need, in one place: shop header, grouped
 * lines, payment details and the WhatsApp share text.
 */
class Receipt
{
    public function __construct(public readonly Sale $sale)
    {
        $sale->loadMissing(['draw.lottery', 'customer', 'seller:id,name', 'payments', 'items.setType', 'gatewayPayment']);
    }

    /** @return array<string, string> */
    public function shop(): array
    {
        return [
            'name' => (string) setting('shop_name'),
            'agency' => (string) setting('agency_number'),
            'address' => (string) setting('address'),
            'phone' => (string) setting('phone'),
            'footer' => (string) setting('receipt_footer'),
        ];
    }

    public function lines(): Collection
    {
        return $this->sale->receiptLines();
    }

    /** "Cash · received ₹700.00 · change ₹50.00" / "UPI · UTR 123456789012" */
    public function paymentSummary(): string
    {
        $payment = $this->sale->payments->first();
        $method = $this->sale->payment_method;

        if (! $payment) {
            return $method->label();
        }

        return match ($method) {
            PaymentMethodType::Cash => 'Cash · received '.inr($payment->raw_payload['received'] ?? $payment->amount).' · change '.inr($payment->raw_payload['change'] ?? 0),
            PaymentMethodType::UpiGateway => 'UPI (gateway)'
                .(($payment->raw_payload['utr'] ?? null) ? ' · UTR '.$payment->raw_payload['utr'] : ' · Ref '.$payment->reference)
                .($this->sale->gatewayPayment?->isReconciled() ? ' · reconciled' : ' · not yet reconciled'),
            default => $method->label().($payment->reference ? ' · Ref '.$payment->reference : ''),
        };
    }

    public function whatsappText(): string
    {
        $sale = $this->sale;
        $shop = $this->shop();

        $rows = $this->lines()->map(function (array $line) {
            $label = $line['is_set']
                ? "{$line['set_type']} {$line['number']} (".Sale::seriesLabel($line['series']).')'
                : "{$line['series'][0]} {$line['number']}";

            return "• {$label} – ".inr($line['amount']);
        })->implode("\n");

        $text = "*{$shop['name']}*\n"
            .($shop['agency'] ? "Agency {$shop['agency']}\n" : '')
            ."Receipt {$sale->invoice_no}\n"
            ."{$sale->draw->lottery->name} {$sale->draw->draw_number} · Draw {$sale->draw->draw_date->format('d M Y')}\n\n"
            ."{$rows}\n\n"
            .'*Total: '.inr($sale->total_amount)."* ({$sale->payment_method->label()})\n"
            .$sale->created_at->format('d M Y, h:i A');

        if ($sale->isCancelled()) {
            $text = "*CANCELLED*\n".$text;
        }

        return $shop['footer'] ? $text."\n\n_{$shop['footer']}_" : $text;
    }

    public function whatsappUrl(): string
    {
        return 'https://wa.me/91'.$this->sale->customer->phone.'?text='.rawurlencode($this->whatsappText());
    }
}
