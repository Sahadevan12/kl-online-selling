<?php

namespace App\Payments;

use App\Enums\PaymentMethodType;
use App\Payments\Contracts\PaymentMethod;
use App\Services\SettingsService;
use Illuminate\Validation\Rule;

/**
 * Customer scans a QR (upi://pay with the exact amount) at the counter;
 * staff check their UPI app and type the 12-digit UTR to confirm.
 */
class ManualUpiPayment implements PaymentMethod
{
    public function __construct(private readonly SettingsService $settings) {}

    public function type(): PaymentMethodType
    {
        return PaymentMethodType::UpiManual;
    }

    public function label(): string
    {
        return 'UPI (scan QR)';
    }

    public function isAvailable(): bool
    {
        return filled($this->settings->get('upi_id'));
    }

    public function rules(string $amount): array
    {
        return [
            'utr' => [
                'required', 'regex:/^\d{12}$/',
                // The same UTR can't confirm two sales.
                Rule::unique('payments', 'reference')->where('method', PaymentMethodType::UpiManual->value),
            ],
        ];
    }

    public function confirm(string $amount, array $input): PaymentResult
    {
        $utr = preg_replace('/\D/', '', (string) ($input['utr'] ?? ''));

        if (strlen($utr) !== 12) {
            return PaymentResult::failed($this->type(), $amount, 'Enter the 12-digit UTR / reference number from the UPI app.');
        }

        return PaymentResult::paid($this->type(), $amount, $utr, [
            'upi_id' => $this->settings->get('upi_id'),
            'utr' => $utr,
        ]);
    }

    /** upi://pay intent for the QR code. */
    public function intentUri(string $amount, string $note): string
    {
        $params = [
            'pa' => $this->settings->get('upi_id'),
            'pn' => $this->settings->get('upi_payee_name') ?: $this->settings->get('shop_name'),
            'am' => $amount,
            'cu' => 'INR',
            'tn' => mb_substr($note, 0, 50),
        ];

        // Some UPI apps reject an encoded "@" in the VPA, so keep it literal.
        return 'upi://pay?'.str_replace('%40', '@', http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }
}
