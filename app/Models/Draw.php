<?php

namespace App\Models;

use App\Enums\DrawStatus;
use App\Enums\TicketStatus;
use Database\Factories\DrawFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Draw extends Model
{
    /** @use HasFactory<DrawFactory> */
    use HasFactory;

    protected $fillable = ['lottery_id', 'draw_number', 'draw_date', 'sale_close_at', 'face_price', 'status', 'closed_at'];

    protected function casts(): array
    {
        return [
            'draw_date' => 'date',
            'sale_close_at' => 'datetime',
            'closed_at' => 'datetime',
            'face_price' => 'decimal:2',
            'status' => DrawStatus::class,
        ];
    }

    public function lottery(): BelongsTo
    {
        return $this->belongsTo(Lottery::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function stockBatches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    /** Draws that still matter at the counter (not final). */
    /** Only draws of lotteries in the categories this shop sells (Settings). */
    public function scopeSoldHere(Builder $query): void
    {
        if (! \App\Support\ShopLotteries::sellsAll()) {
            $query->whereHas('lottery', fn (Builder $q) => $q->whereIn('category', \App\Support\ShopLotteries::values()));
        }
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [DrawStatus::Draft->value, DrawStatus::OnSale->value]);
    }

    /** Draws whose sales window is over but which are not closed yet. */
    public function scopeDueForClosing(Builder $query): void
    {
        $query->open()->where('sale_close_at', '<=', now());
    }

    /** Adds available_count, held_count, sold_count, unsold_count, damaged_count, tickets_count. */
    public function scopeWithStockCounts(Builder $query): void
    {
        $counts = ['tickets'];
        foreach (TicketStatus::cases() as $status) {
            $counts["tickets as {$status->value}_count"] = fn (Builder $q) => $q->where('status', $status->value);
        }

        $query->withCount($counts);
    }

    public function isFinal(): bool
    {
        return $this->status->isFinal();
    }

    /** Stock can be added / adjusted only before the sale close time of a non-final draw. */
    public function acceptsStock(): bool
    {
        return ! $this->isFinal() && $this->sale_close_at->isFuture();
    }

    /** Tickets can be sold only while the draw is on sale and before sale_close_at. */
    public function isSellable(): bool
    {
        return $this->status === DrawStatus::OnSale && $this->sale_close_at->isFuture();
    }

    /** @return list<string> */
    public function series(): array
    {
        return array_values($this->lottery->series ?? []);
    }

    public function label(): string
    {
        return "{$this->lottery->name} · {$this->draw_number} · {$this->draw_date->format('d M')}";
    }
}
