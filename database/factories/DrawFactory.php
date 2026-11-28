<?php

namespace Database\Factories;

use App\Enums\DrawStatus;
use App\Models\Draw;
use App\Models\Lottery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Draw>
 */
class DrawFactory extends Factory
{
    public function definition(): array
    {
        $drawDate = now()->addDays(3)->startOfDay();

        return [
            'lottery_id' => Lottery::factory(),
            'draw_number' => strtoupper(fake()->unique()->bothify('??-###')),
            'draw_date' => $drawDate,
            'sale_close_at' => $drawDate->copy()->setTime(13, 0),
            'face_price' => fn (array $attributes) => Lottery::find($attributes['lottery_id'])?->face_price ?? 50,
            'status' => DrawStatus::OnSale,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => DrawStatus::Draft]);
    }

    public function closed(): static
    {
        return $this->state(['status' => DrawStatus::Closed, 'closed_at' => now()]);
    }

    /** Sales window already over but not closed yet (what the scheduler picks up). */
    public function pastCloseTime(): static
    {
        return $this->state([
            'draw_date' => now()->startOfDay(),
            'sale_close_at' => now()->subMinutes(5),
        ]);
    }
}
