<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Shop-wide settings stored as key/value rows and cached forever
 * (the cache is flushed on every save).
 */
class SettingsService
{
    public const CACHE_KEY = 'luckydesk.settings';

    /** Defaults used when a key has never been saved. */
    public const DEFAULTS = [
        'shop_name' => 'LuckyDesk Lottery Agency',
        'agency_number' => '',
        'address' => '',
        'phone' => '',
        'upi_id' => '',
        'upi_payee_name' => '',
        'hold_minutes' => 10,
        'reservation_hours' => 4,
        'receipt_footer' => 'Tickets once sold are not returnable. Please verify results at the official Kerala Lotteries website.',
        // Public, view-only "available tickets" page shared with customers on WhatsApp.
        'public_stock_enabled' => false,
        'public_stock_token' => '',
        // Shown on the customer page header.
        'shop_whatsapp' => '',
        'shop_email' => '',
        'shop_website' => '',
        'about_text' => 'We sell genuine Kerala State Lottery tickets at the printed price. Pick your numbers here and collect them at our shop.',
        'logo_path' => '',   // relative to public/, set by the logo upload
        'banner_path' => '', // customer page hero image, relative to public/
        // Lottery categories this shop sells: all, weekly or bumper (ShopLotteries).
        'sells' => 'all',
    ];

    protected const INTEGER_KEYS = ['hold_minutes', 'reservation_hours'];

    protected const BOOLEAN_KEYS = ['public_stock_enabled'];

    /** @var array<string, mixed>|null */
    protected ?array $memo = null;

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->pluck('value', 'key')->all());

        $values = array_merge(self::DEFAULTS, $stored);

        foreach (self::INTEGER_KEYS as $key) {
            $values[$key] = (int) $values[$key];
        }

        foreach (self::BOOLEAN_KEYS as $key) {
            $values[$key] = filter_var($values[$key], FILTER_VALIDATE_BOOL);
        }

        return $this->memo = $values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /**
     * Persist the given values. Unknown keys are ignored.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array{from: mixed, to: mixed}> the keys that actually changed
     */
    public function set(array $values): array
    {
        $current = $this->all();
        $changes = [];

        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::DEFAULTS)) {
                continue;
            }

            $value = $value === null ? '' : (string) $value;

            if ((string) $current[$key] === $value) {
                continue;
            }

            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            $changes[$key] = ['from' => $current[$key], 'to' => $value];
        }

        $this->flush();

        return $changes;
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->memo = null;
    }

    /** New secret for the public stock link; old shared links stop working. */
    public function regeneratePublicStockToken(): string
    {
        $token = Str::lower(Str::random(24));
        $this->set(['public_stock_token' => $token]);

        return $token;
    }

    /** The customer-facing "available tickets" link, or null when switched off. */
    public function publicStockUrl(?int $drawId = null): ?string
    {
        if (! $this->get('public_stock_enabled') || blank($this->get('public_stock_token'))) {
            return null;
        }

        return route('public.stock', array_filter(['token' => $this->get('public_stock_token'), 'draw' => $drawId]));
    }
}
