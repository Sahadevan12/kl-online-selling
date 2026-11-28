<?php

return [

    /*
    | Invoice numbers look like LD-2026-000123.
    */
    'invoice_prefix' => env('LUCKYDESK_INVOICE_PREFIX', 'LD'),

    /*
    | Optional UPI payment gateway: YouPI-PG (self-hosted).
    | https://github.com/youpi-pg/YouPI-PG
    |
    | Disabled by default. YouPI is an experimental, self-hosted project
    | (not bank/NPCI-approved). LuckyDesk only uses it as a helper: it shows
    | the gateway's QR and what the gateway observed (status, UTR); a staff
    | member still confirms the sale.
    |
    | Point YouPI's merchant webhook at  {APP_URL}/webhooks/youpi
    */
    'youpi' => [
        'enabled' => (bool) env('YOUPI_ENABLED', false),
        'base_url' => rtrim((string) env('YOUPI_BASE_URL', ''), '/'),   // e.g. http://192.168.1.20:7000
        'merchant_id' => env('YOUPI_MERCHANT_ID'),                       // sent as X-Merchant-Id
        'webhook_secret' => env('YOUPI_WEBHOOK_SECRET'),
        'timeout' => (int) env('YOUPI_TIMEOUT', 8),
        // Signed webhooks older than this are rejected (must cover YouPI's 1h retry window).
        'webhook_max_age_minutes' => (int) env('YOUPI_WEBHOOK_MAX_AGE', 120),
    ],

];
