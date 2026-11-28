<?php

namespace App\Http\Controllers;

use App\Payments\Youpi\YoupiGateway;
use App\Payments\Youpi\YoupiSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /webhooks/youpi  (no session, no CSRF; authenticated by HMAC signature)
 */
class YoupiWebhookController extends Controller
{
    public function __invoke(Request $request, YoupiGateway $gateway): JsonResponse
    {
        if (! config('luckydesk.youpi.enabled')) {
            return response()->json(['error' => 'Gateway disabled'], 404);
        }

        $raw = $request->getContent();

        $valid = YoupiSignature::verify(
            (string) config('luckydesk.youpi.webhook_secret'),
            $raw,
            $request->header('X-Gateway-Signature'),
            $request->header('X-Gateway-Signature-V2'),
            $request->header('X-Gateway-Timestamp'),
            (int) config('luckydesk.youpi.webhook_max_age_minutes', 120),
        );

        if (! $valid) {
            return response()->json(['error' => 'Invalid webhook signature'], 401);
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid JSON'], 400);
        }

        $gateway->handleWebhook($payload, $request->header('X-Gateway-Delivery-Id'), $request->header('X-Gateway-Event'));

        return response()->json(['received' => true]);
    }
}
