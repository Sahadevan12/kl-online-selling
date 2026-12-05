<?php

namespace App\Models;

use App\Enums\LotteryCategory;
use Database\Factories\LotteryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property list<string> $series
 */
class Lottery extends Model
{
    /** @use HasFactory<LotteryFactory> */
    use HasFactory;

    protected $fillable = ['name', 'code', 'category', 'draw_day', 'draw_month', 'face_price', 'first_prize', 'series', 'is_active'];

    public const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    protected function casts(): array
    {
        return [
            'category' => LotteryCategory::class,
            'face_price' => 'decimal:2',
            'series' => 'array',
            'is_active' => 'boolean',
            'draw_day' => 'integer',
            'draw_month' => 'integer',
        ];
    }

    /** "Every Monday", "Draw in January" or null. */
    public function scheduleLabel(): ?string
    {
        if ($this->category === LotteryCategory::Weekly && $this->draw_day !== null) {
            return 'Every '.self::DAYS[$this->draw_day];
        }
        if ($this->category === LotteryCategory::Bumper && $this->draw_month) {
            return 'Draw in '.date('F', mktime(0, 0, 0, $this->draw_month, 1));
        }

        return null;
    }

    /**
     * Next draw date for a weekly lottery whose sales (1:00 PM) haven't
     * closed yet; null when the day isn't set or it's a bumper.
     */
    public function nextDrawDate(): ?\Illuminate\Support\Carbon
    {
        if ($this->category !== LotteryCategory::Weekly || $this->draw_day === null) {
            return null;
        }

        $date = now()->startOfDay();
        while ($date->dayOfWeek !== $this->draw_day || $date->copy()->setTime(13, 0)->isPast()) {
            $date->addDay();
        }

        return $date;
    }

    public function draws(): HasMany
    {
        return $this->hasMany(Draw::class);
    }

    public function setSeries(): HasMany
    {
        return $this->hasMany(LotterySetSeries::class);
    }

    /** Only the categories this shop sells (Settings). */
    public function scopeSoldHere(Builder $query): void
    {
        if (! \App\Support\ShopLotteries::sellsAll()) {
            $query->whereIn('category', \App\Support\ShopLotteries::values());
        }
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Suggest series names: first letter of the code + A, B, C…, skipping
     * I and O (as printed on Kerala tickets), e.g. W → WA, WB, … WM;
     * KR → KA, KB, … The owner can edit the result.
     *
     * @return list<string>
     */
    public static function suggestSeries(string $code, int $count): array
    {
        $letters = array_values(array_diff(range('A', 'Z'), ['I', 'O']));
        $prefix = mb_substr(strtoupper(trim($code)), 0, 1);

        return array_map(fn ($letter) => $prefix.$letter, array_slice($letters, 0, max(1, min($count, 24))));
    }
}
