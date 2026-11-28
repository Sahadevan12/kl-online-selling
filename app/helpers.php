<?php

use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Model;

if (! function_exists('setting')) {
    /**
     * Read a shop setting (see SettingsService::DEFAULTS for keys).
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingsService::class)->get($key, $default);
    }
}

if (! function_exists('inr')) {
    /**
     * Format an amount in Indian Rupees with Indian digit grouping: ₹12,34,567.00
     */
    function inr(float|int|string|null $amount, bool $symbol = true, int $decimals = 2): string
    {
        $amount = (float) $amount;
        $negative = $amount < 0;

        [$integer, $fraction] = array_pad(explode('.', number_format(abs($amount), $decimals, '.', '')), 2, null);

        if (strlen($integer) > 3) {
            $head = substr($integer, 0, -3);
            $head = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $head);
            $integer = $head.','.substr($integer, -3);
        }

        $formatted = $integer.($fraction !== null ? '.'.$fraction : '');

        return ($negative ? '-' : '').($symbol ? '₹' : '').$formatted;
    }
}

if (! function_exists('log_activity')) {
    /**
     * @param  array<string, mixed>  $meta
     */
    function log_activity(string $action, ?Model $subject = null, array $meta = []): ActivityLog
    {
        return app(ActivityLogger::class)->log($action, $subject, $meta);
    }
}
