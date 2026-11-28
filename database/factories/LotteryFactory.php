<?php

namespace Database\Factories;

use App\Enums\LotteryCategory;
use App\Models\Lottery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lottery>
 */
class LotteryFactory extends Factory
{
    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->lexify('??'));

        return [
            'name' => ucfirst(fake()->word()).' Lottery',
            'code' => $code,
            'category' => LotteryCategory::Weekly,
            'face_price' => 50,
            'series' => Lottery::suggestSeries($code, 12),
            'is_active' => true,
        ];
    }

    public function bumper(): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => LotteryCategory::Bumper,
            'face_price' => 400,
            'series' => Lottery::suggestSeries($attributes['code'], 10),
        ]);
    }
}
