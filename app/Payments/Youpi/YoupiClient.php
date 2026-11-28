<?php

namespace App\Payments\Youpi;

use App\Exceptions\BusinessRuleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP client for a self-hosted YouPI-PG server (openapi.yaml):
 *   POST /api/v1/payments              create a checkout session
 *   GET  /api/v1/payments/{id}         session status
 *   POST /api/v1/checkout/{id}/cancel  cancel a session
 * Amounts are rupee strings with 2 decimals ("650.00").
 */
class YoupiClient
{
    public function isConfigured(): bool
    {
        return filled(config('luckydesk.youpi.base_url')) && filled(config('luckydesk.youpi.webhook_secret'));
    }

    /**
     * @param  array{name?: string, phoneNumber?: string}  $customer
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed> paymentId, orderId, amount, status, checkoutUrl, …
     */
    public function createPayment(string $orderId, string $amount, array $customer = [], string $description = '', array $metadata = []): array
    {
        $response = $this->send(fn (PendingRequest $http) => $http
            ->withHeaders(['Idempotency-Key' => $orderId])
            ->post('/api/v1/payments', array_filter([
                'orderId' => $orderId,
                'amount' => $amount,
                'currency' => 'INR',
                'customer' => array_filter($customer) ?: null,
                'description' => $description ?: null,
                'metadata' => $metadata ?: null,
            ], fn ($v) => $v !== null)));

        $data = $response->json() ?? [];

        if (empty($data['paymentId'])) {
            throw new BusinessRuleException('The payment gateway did not return a payment id.');
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function status(string $paymentId): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/api/v1/payments/'.rawurlencode($paymentId)))->json() ?? [];
    }

    public function cancel(string $paymentId): void
    {
        $this->send(fn (PendingRequest $http) => $http->post('/api/v1/checkout/'.rawurlencode($paymentId).'/cancel'));
    }

    private function send(callable $call): Response
    {
        if (! $this->isConfigured()) {
            throw new BusinessRuleException('The UPI gateway is not configured (YOUPI_BASE_URL / YOUPI_WEBHOOK_SECRET).');
        }

        $http = Http::baseUrl(config('luckydesk.youpi.base_url'))
            ->acceptJson()
            ->asJson()
            ->timeout(config('luckydesk.youpi.timeout', 8))
            ->when(filled(config('luckydesk.youpi.merchant_id')), fn (PendingRequest $h) => $h->withHeaders(['X-Merchant-Id' => config('luckydesk.youpi.merchant_id')]));

        try {
            $response = $call($http);
        } catch (ConnectionException $e) {
            report($e);
            throw new BusinessRuleException('Could not reach the UPI gateway. Use "UPI (scan QR)" or cash instead.');
        }

        if ($response->failed()) {
            $message = $response->json('message') ?? $response->json('error') ?? $response->reason();
            throw new BusinessRuleException('UPI gateway error ('.$response->status().'): '.(is_string($message) ? $message : 'request failed').'.');
        }

        return $response;
    }
}
