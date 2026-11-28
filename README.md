# LuckyDesk

Stock and counter-sales management for an **authorised Kerala State Lottery agent shop**.
Paper tickets only, sold in person at the counter: there is no public website or online checkout.

Laravel 12 · Livewire 3 (Breeze) · Alpine · Tailwind · MySQL/MariaDB · spatie/laravel-permission ·
maatwebsite/excel · barryvdh/laravel-dompdf · simple-qrcode · Chart.js · Pest.

## Legal rules enforced in code

| Rule | Where |
|---|---|
| Selling price = printed face value, never editable at the counter | `draws.face_price` (copied from the lottery). `SaleService` always prices from the draw, never from input, and the face price is locked once a ticket of the draw is sold |
| No sales after `sale_close_at` | `Draw::isSellable()` is checked when holding, reserving and inside the sale transaction |
| Leftover stock becomes UNSOLD at sale close | `luckydesk:close-due-draws` (every minute) → `UnsoldService::closeDraw()` |
| Counter sales only | No public routes: `/` redirects to sign-in, and registration is disabled |

## Setup (Windows / XAMPP)

```powershell
composer install
npm install
copy .env.example .env
php artisan key:generate
# create the MySQL databases "luckydesk" (app) and "luckydesk_test" (tests), utf8mb4
php artisan migrate --seed
npm run build
php artisan serve
```

Keep the scheduler running. It closes draws, expires holds and expires reservations:

```powershell
php artisan schedule:work          # development
# server cron:  * * * * * cd /path/to/luckydesk && php artisan schedule:run >> /dev/null 2>&1
```

| Scheduled command | Every | Does |
|---|---|---|
| `luckydesk:close-due-draws` | minute | closes draws past sale close and marks remaining stock UNSOLD |
| `luckydesk:release-expired-holds` | minute | returns expired sell-screen holds to stock |
| `luckydesk:expire-reservations` | minute | expires phone reservations and releases their tickets |

Expired holds also count as free immediately (a "lazy check"), so the jobs are a cleanup, not a requirement for correctness.

### Demo accounts (seeded; password `password` — change before going live)

| Email | Role |
|---|---|
| owner@luckydesk.test | Owner (everything) |
| anu@luckydesk.test | Counter staff |
| biju@luckydesk.test | Counter staff |

The seeders create two weekly lotteries (12 series, ₹50) and one bumper (10 series, ₹400). They add upcoming draws with 2,000 tickets (full sets, half sets and singles), plus a week of demo sales on two closed past draws for the dashboards (`DemoSalesSeeder`).

### `.env` keys

| Key | Default | |
|---|---|---|
| `APP_TIMEZONE` | `Asia/Kolkata` | all dates and times are IST |
| `DB_*` | mysql / `luckydesk` | |
| `DB_TIMEZONE` | `+05:30` | MySQL session time zone |
| `QUEUE_CONNECTION` | `database` | |
| `LUCKYDESK_INVOICE_PREFIX` | `LD` | invoice numbers like `LD-2026-000123` |

Shop details, UPI ID, hold minutes and reservation hours are set on the **Settings** page, not in `.env`.

## Roles

* **Owner**: everything.
* **Counter staff (employee)**: sell, view stock, see *their own* sales and receipts, and manage phone reservations. Staff cannot change stock, cancel sales, or see other staff's sales figures.

Permissions are listed in `app/Enums/Permission.php`, and `app/Enums/Role.php` maps them to roles. Re-sync after changing them:

```powershell
php artisan db:seed --class=RolesAndPermissionsSeeder
```

## How it works

* **Stock** (`StockImportService`): add stock by range, by set, or by Excel/CSV import. Every entry is previewed first (duplicates, unknown series, wrong digit count, closed draw) and is recorded as an undoable stock batch.
* **Sell screen** (`TicketHoldService`): picking a ticket or set *holds* it in a transaction with `SELECT … FOR UPDATE`. The update only touches still-free rows and checks the affected row count, so two counters can never hold or sell the same ticket. A set can be picked only when every one of its series is free.
* **Checkout** (`SaleService` + `app/Payments`): customer, then payment, then receipt. The `PaymentMethod` interface has two drivers: `CashPayment` (shows change) and `ManualUpiPayment` (QR for the exact amount, confirmed with the 12-digit UTR). Tickets become SOLD only inside the payment transaction.
* **Receipts**: on screen, 80mm thermal print, A4 PDF, and a WhatsApp share link (`wa.me`, no API).
* **Phone reservations** (`ReservationService`): pick tickets, then choose *Reserve for phone customer*. The tickets stay held for `reservation_hours` (never past sale close). *Customer is here · take payment* turns the reservation into a sale.
* **Reports** (`ReportService`): owner dashboard, unsold report with Excel/PDF export, staff performance, and the activity log.

## Tests

```powershell
php artisan test
```

Tests run against MySQL (`luckydesk_test`, see `phpunit.xml`), so row locks and the `JSON`/`DECIMAL` columns behave as in production.

## Not built (optional)

* **Phase 5: UPI gateway driver + webhook.** Skipped for now. Add a `GatewayPayment` driver to `PaymentMethodRegistry`. It will need a pending-sale path, because `PaymentMethod::confirm()` is synchronous today.
* **Draw results** and highlighting winning tickets among sold ones.
