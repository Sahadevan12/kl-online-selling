<?php

namespace App\Http\Controllers;

use App\Models\GatewayPayment;
use App\Payments\Youpi\YoupiClient;
use App\Payments\Youpi\YoupiGateway;
use App\Payments\Youpi\YoupiSignature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Fake YouPI checkout for local testing (YOUPI_BASE_URL=sandbox).
 * Its buttons build the same signed webhook YouPI would, verify the
 * signature and pass it to the same handler as /webhooks/youpi, so status
 * updates behave as in production. No real money moves.
 */
class YoupiSandboxController extends Controller
{
    public function checkout(string $paymentId): View
    {
        $session = $this->session($paymentId);

        return view('youpi-sandbox.checkout', [
            'session' => $session,
            'state' => Cache::get(YoupiClient::sandboxKey($paymentId), []),
            'upi' => 'upi://pay?pa=sandbox@youpi&pn=YouPI%20Sandbox&am='.$session->amount.'&cu=INR&tn='.$session->order_id,
        ]);
    }

    public function simulate(Request $request, string $paymentId, YoupiGateway $gateway): RedirectResponse
    {
        $session = $this->session($paymentId);
        $event = $request->validate(['event' => ['required', 'in:OBSERVED_SUCCESS,RECONCILED,FAILED,EXPIRED,WRONG_AMOUNT']])['event'];

        $amount = $event === 'WRONG_AMOUNT'
            ? number_format((float) $session->amount + 1, 2, '.', '')
            : (string) $session->amount;
        $realEvent = $event === 'WRONG_AMOUNT' ? 'OBSERVED_SUCCESS' : $event;
        $utr = $session->utr ?: (string) random_int(100000000000, 999999999999);

        $payload = [
            'event' => $realEvent,
            'settlementState' => $realEvent === 'RECONCILED' ? 'RECONCILED' : 'NOT_RECONCILED',
            'paymentId' => $session->payment_id,
            'orderId' => $session->order_id,
            'amount' => $amount,
            'amountPaise' => (int) round((float) $amount * 100),
            'utr' => in_array($realEvent, ['OBSERVED_SUCCESS', 'RECONCILED'], true) ? $utr : null,
            'verificationLevel' => $realEvent === 'RECONCILED' ? 2 : ($realEvent === 'OBSERVED_SUCCESS' ? 1 : 0),
            'method' => 'UPI',
            'deliveryId' => (string) Str::uuid(),
            'timestamp' => (int) floor(microtime(true) * 1000),
        ];

        // What the status endpoint will report from now on.
        Cache::put(YoupiClient::sandboxKey($paymentId), [
            'paymentId' => $session->payment_id,
            'status' => $realEvent === 'OBSERVED_SUCCESS' ? 'SUCCESS' : $realEvent,
            'amount' => $amount,
            'verificationLevel' => $payload['verificationLevel'],
        ], now()->addHours(2));

        // Sign it like YouPI, verify it like the webhook endpoint, then hand it to the
        // same handler. (Done in-process: `artisan serve` answers one request at a time.)
        $raw = json_encode($payload);
        $ts = (string) $payload['timestamp'];
        $secret = (string) config('luckydesk.youpi.webhook_secret');

        $verified = YoupiSignature::verify($secret, $raw, YoupiSignature::sign($secret, $raw), YoupiSignature::sign($secret, $ts.'.'.$raw), $ts);

        if ($verified) {
            $gateway->handleWebhook(json_decode($raw, true), $payload['deliveryId'], $realEvent);
        }

        return redirect()
            ->route('youpi.sandbox.checkout', $paymentId)
            ->with('sandbox_result', $verified
                ? "Sent signed {$event} webhook. LuckyDesk accepted it."
                : 'Signature check failed: is YOUPI_WEBHOOK_SECRET set?');
    }

    private function session(string $paymentId): GatewayPayment
    {
        abort_unless(app(YoupiClient::class)->isSandbox(), 404);

        return GatewayPayment::query()->where('payment_id', $paymentId)->firstOrFail();
    }
}
