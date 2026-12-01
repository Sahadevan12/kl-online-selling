<?php

namespace App\Providers;

use App\Models\Draw;
use App\Models\Lottery;
use App\Models\SetType;
use App\Models\StockBatch;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(ActivityLogger::class);
    }

    public function boot(): void
    {
        // Short, stable names in activity_logs.subject_type instead of class names.
        Relation::morphMap([
            'user' => User::class,
            'lottery' => Lottery::class,
            'draw' => Draw::class,
            'ticket' => Ticket::class,
            'set_type' => SetType::class,
            'stock_batch' => StockBatch::class,
            'sale' => \App\Models\Sale::class,
            'customer' => \App\Models\Customer::class,
            'reservation' => \App\Models\Reservation::class,
        ]);

        // Catch lazy-loading / mass-assignment mistakes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Behind shared-hosting proxies the request may look like http; keep links on https.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
