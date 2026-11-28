<?php

namespace Database\Seeders;

use App\Enums\SetTypeScope;
use App\Models\SetType;
use Illuminate\Database\Seeder;

class SetTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['name' => 'Single', 'applies_to' => SetTypeScope::Weekly, 'series_count' => 1, 'sort_order' => 10],
            ['name' => 'Half set', 'applies_to' => SetTypeScope::Weekly, 'series_count' => 6, 'sort_order' => 20],
            ['name' => 'Full set', 'applies_to' => SetTypeScope::Weekly, 'series_count' => null, 'sort_order' => 30],
            ['name' => 'Bumper single', 'applies_to' => SetTypeScope::Bumper, 'series_count' => 1, 'sort_order' => 40],
            ['name' => 'Bumper set', 'applies_to' => SetTypeScope::Bumper, 'series_count' => null, 'sort_order' => 50],
        ];

        foreach ($types as $type) {
            SetType::updateOrCreate(['name' => $type['name']], $type + ['is_active' => true]);
        }
    }
}
