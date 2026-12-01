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

    protected $fillable = ['name', 'code', 'category', 'face_price', 'first_prize', 'series', 'is_active'];

    protected function casts(): array
    {
        return [
            'category' => LotteryCategory::class,
            'face_price' => 'decimal:2',
            'series' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function draws(): HasMany
    {
        return $this->hasMany(Draw::class);
    }

    public function setSeries(): HasMany
    {
        return $this->hasMany(LotterySetSeries::class);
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
