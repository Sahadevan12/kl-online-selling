<?php

namespace Database\Seeders;

use App\Services\SettingsService;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(SettingsService $settings): void
    {
        $settings->set([
            // Demo values: replace with the real shop details on the Settings page.
            'shop_name' => 'LuckyDesk Demo Lottery Agency',
            'agency_number' => 'DEMO-0001',
            'address' => 'Main Road, Thiruvananthapuram, Kerala',
            'phone' => '0471 0000000',
            'upi_id' => 'luckydesk.demo@upi',
            'upi_payee_name' => 'LuckyDesk Demo',
            'hold_minutes' => 10,
            'reservation_hours' => 4,
            'receipt_footer' => SettingsService::DEFAULTS['receipt_footer'],
        ]);
    }
}
