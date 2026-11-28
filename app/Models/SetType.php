<?php

namespace App\Models;

use App\Enums\LotteryCategory;
use App\Enums\SetTypeScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A way of selling tickets: Single (1 series), Half set (N series),
 * Full set (every series). A "set" is the same 6-digit number across
 * all of its series.
 */
class SetType extends Model
{
    protected $fillable = ['name', 'applies_to', 'series_count', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'applies_to' => SetTypeScope::class,
            'series_count' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeForCategory(Builder $query, LotteryCategory $category): void
    {
        $query->whereIn('applies_to', [SetTypeScope::Both->value, $category->value]);
    }

    public function isFullSet(): bool
    {
        return $this->series_count === null;
    }

    public function isSingle(): bool
    {
        return $this->series_count === 1;
    }

    /** A partial set needs the owner (or the default) to pick which series it uses. */
    public function isPartialSet(): bool
    {
        return $this->series_count !== null && $this->series_count > 1;
    }

    public function appliesTo(LotteryCategory $category): bool
    {
        return $this->applies_to->covers($category);
    }

    public function sizeLabel(): string
    {
        return $this->series_count === null ? 'All series' : $this->series_count.' series';
    }

    /**
     * The series a set of this type covers for the given lottery.
     * Singles return [] because they can be any one series.
     *
     * @return list<string>
     */
    public function seriesFor(Lottery $lottery): array
    {
        $all = array_values($lottery->series ?? []);

        if ($this->series_count === null) {
            return $all;
        }

        if ($this->series_count === 1 || $this->series_count > count($all)) {
            return [];
        }

        $configured = $lottery->relationLoaded('setSeries')
            ? $lottery->setSeries->firstWhere('set_type_id', $this->id)
            : $lottery->setSeries()->where('set_type_id', $this->id)->first();

        if ($configured) {
            $chosen = array_values(array_intersect($all, $configured->series));
            if (count($chosen) === $this->series_count) {
                return $chosen;
            }
        }

        return array_slice($all, 0, $this->series_count);
    }
}
