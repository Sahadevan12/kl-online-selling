<?php

use App\Enums\Permission;
use App\Http\Controllers\PublicStockController;
use App\Http\Controllers\ReceiptController;
use App\Livewire\Sales\SaleIndex;
use App\Livewire\Sales\SaleShow;
use App\Http\Controllers\StockTemplateController;
use App\Http\Controllers\UnsoldExportController;
use App\Http\Controllers\YoupiSandboxController;
use App\Http\Controllers\YoupiWebhookController;
use App\Livewire\ActivityLog\ActivityLogIndex;
use App\Livewire\Dashboard;
use App\Livewire\Reservations\ConvertReservation;
use App\Livewire\Reservations\RequestIndex;
use App\Livewire\Reservations\ReservationIndex;
use App\Livewire\Reports\StaffPerformance;
use App\Livewire\Reports\UnsoldReport;
use App\Livewire\Draws\DrawIndex;
use App\Livewire\Lotteries\LotteryIndex;
use App\Livewire\Sell\Checkout;
use App\Livewire\Sell\TicketPicker;
use App\Livewire\SetTypes\SetTypeIndex;
use App\Livewire\Settings\EditSettings;
use App\Livewire\Stock\StockEntry;
use App\Livewire\Stock\StockWeek;
use App\Livewire\Stock\StockIndex;
use App\Livewire\Users\UserIndex;
use Illuminate\Support\Facades\Route;

/*
| LuckyDesk is an in-shop tool only. There is deliberately no public
| storefront or online checkout: the root URL goes straight to sign-in.
*/
Route::redirect('/', '/dashboard');

// Customer-facing, VIEW-ONLY list of available ticket numbers (shared on WhatsApp).
// Off unless the owner enables it in Settings; secret token in the URL.
Route::get('stock-list/{token}', [PublicStockController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('public.stock');
Route::get('stock-list/{token}/bookings', [PublicStockController::class, 'bookings'])
    ->middleware('throttle:30,1')
    ->name('public.stock.bookings');
Route::get('stock-list/{token}/taken', [PublicStockController::class, 'taken'])
    ->middleware('throttle:60,1')
    ->name('public.stock.taken');
Route::post('stock-list/{token}/request', [PublicStockController::class, 'submit'])
    ->middleware('throttle:5,1')
    ->name('public.stock.request');

// Fake YouPI checkout for local testing (YOUPI_BASE_URL=sandbox). Never registered in production.
if (app()->environment(['local', 'testing'])) {
    Route::middleware('auth')->prefix('youpi-sandbox')->name('youpi.sandbox.')->group(function () {
        Route::get('checkout/{paymentId}', [YoupiSandboxController::class, 'checkout'])->name('checkout');
        Route::post('checkout/{paymentId}', [YoupiSandboxController::class, 'simulate'])->name('simulate');
    });
}

// Payment gateway webhook (YouPI-PG). Authenticated by HMAC signature, not session.
Route::post('webhooks/youpi', YoupiWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.youpi');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', Dashboard::class)->name('dashboard');
    Route::view('profile', 'profile')->name('profile');

    // Counter sales
    Route::middleware('can:'.Permission::SellTickets->value)->group(function () {
        Route::get('sell', TicketPicker::class)->name('sell.index');
        Route::get('sell/checkout', Checkout::class)->name('sell.checkout');
    });

    // Phone reservations (shared across the counter)
    Route::middleware('can:'.Permission::ManageReservations->value)->group(function () {
        Route::get('reservations', ReservationIndex::class)->name('reservations.index');
        Route::get('requests', RequestIndex::class)->name('requests.index');
        Route::get('reservations/{reservation}/collect', ConvertReservation::class)->name('reservations.convert');
    });

    // Sales and receipts (SalePolicy: employees see only their own)
    Route::get('my-sales', SaleIndex::class)
        ->middleware('can:'.Permission::ViewOwnSales->value)
        ->name('sales.mine');
    Route::get('sales', SaleIndex::class)
        ->middleware('can:'.Permission::ViewAllSales->value)
        ->name('sales.index');
    Route::get('sales/{sale}', SaleShow::class)->name('sales.show');
    Route::get('sales/{sale}/receipt', [ReceiptController::class, 'thermal'])->name('sales.receipt.thermal');
    Route::get('sales/{sale}/receipt.pdf', [ReceiptController::class, 'pdf'])->name('sales.receipt.pdf');

    // Stock (employees can view)
    Route::get('stock', StockIndex::class)
        ->middleware('can:'.Permission::ViewStock->value)
        ->name('stock.index');

    // Owner: stock entry
    Route::middleware('can:'.Permission::ManageStock->value)->group(function () {
        Route::get('stock/template', StockTemplateController::class)->name('stock.template');
        Route::get('stock/week', StockWeek::class)->name('stock.week');
        Route::get('stock/{draw}/add', StockEntry::class)->name('stock.add');
    });

    // Owner: lotteries, draws, set types
    Route::middleware('can:'.Permission::ManageLotteries->value)->group(function () {
        Route::get('lotteries', LotteryIndex::class)->name('lotteries.index');
        Route::get('draws', DrawIndex::class)->name('draws.index');
        Route::get('set-types', SetTypeIndex::class)->name('set-types.index');
    });

    // Owner: reports
    Route::middleware('can:'.Permission::ViewReports->value)->prefix('reports')->name('reports.')->group(function () {
        Route::get('unsold', UnsoldReport::class)->name('unsold');
        Route::get('unsold/excel', [UnsoldExportController::class, 'excel'])->name('unsold.excel');
        Route::get('unsold/pdf', [UnsoldExportController::class, 'pdf'])->name('unsold.pdf');
        Route::get('performance', StaffPerformance::class)->name('performance');
    });

    // Owner: admin
    Route::get('activity', ActivityLogIndex::class)
        ->middleware('can:'.Permission::ViewActivityLog->value)
        ->name('activity.index');

    Route::get('settings', EditSettings::class)
        ->middleware('can:'.Permission::ManageSettings->value)
        ->name('settings.edit');

    Route::get('users', UserIndex::class)
        ->middleware('can:'.Permission::ManageUsers->value)
        ->name('users.index');
});

require __DIR__.'/auth.php';
