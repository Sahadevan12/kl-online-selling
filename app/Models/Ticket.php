<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    protected $fillable = [
        'draw_id', 'series', 'number', 'status', 'held_by', 'hold_expires_at',
        'hold_group', 'hold_set_type_id', 'reservation_id', 'customer_request_id', 'sale_id', 'stock_batch_id', 'photo_id', 'note',
    ];

    /** Columns cleared whenever a hold (or reservation) ends. */
    public const CLEARED_HOLD = [
        'held_by' => null,
        'hold_expires_at' => null,
        'hold_group' => null,
        'hold_set_type_id' => null,
        'reservation_id' => null,
        'customer_request_id' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'hold_expires_at' => 'datetime',
        ];
    }

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    /** The customer booking (shared link) holding this ticket, if any. */
    public function customerRequest(): BelongsTo
    {
        return $this->belongsTo(CustomerRequest::class);
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by');
    }

    public function holdSetType(): BelongsTo
    {
        return $this->belongsTo(SetType::class, 'hold_set_type_id');
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(TicketPhoto::class, 'photo_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** Every sale this ticket has been part of (a cancelled sale keeps its items). */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function scopeStatus(Builder $query, TicketStatus ...$statuses): void
    {
        $query->whereIn('status', array_map(fn (TicketStatus $s) => $s->value, $statuses));
    }

    /**
     * Free to pick right now: available, or held but the hold has expired
     * (expired holds count as free even before the cleanup job runs).
     */
    public function scopeSellable(Builder $query): void
    {
        $query->where(function (Builder $q) {
            $q->where('status', TicketStatus::Available->value)
                ->orWhere(fn (Builder $h) => $h->where('status', TicketStatus::Held->value)->where('hold_expires_at', '<=', now()));
        });
    }

    /** Held and the hold has not expired (counter holds and reservations). */
    public function scopeActiveHold(Builder $query): void
    {
        $query->where('status', TicketStatus::Held->value)->where('hold_expires_at', '>', now());
    }

    /** A staff member's live sell-screen selection (not phone reservations). */
    public function scopeCounterHold(Builder $query): void
    {
        $query->activeHold()->whereNull('reservation_id');
    }

    /**
     * Tickets that have never been part of a sale, so they may be deleted
     * as a stock-entry mistake.
     */
    public function scopeNeverSold(Builder $query): void
    {
        $query->whereNull('sale_id')->whereDoesntHave('saleItems');
    }

    public function isSellableNow(): bool
    {
        return $this->status === TicketStatus::Available
            || ($this->status === TicketStatus::Held && $this->hold_expires_at?->lessThanOrEqualTo(now()));
    }

    public function isHeldBy(User|int $user): bool
    {
        $id = $user instanceof User ? $user->id : $user;

        return $this->status === TicketStatus::Held
            && $this->held_by === $id
            && $this->reservation_id === null
            && $this->hold_expires_at?->isFuture();
    }

    public function label(): string
    {
        return "{$this->series} {$this->number}";
    }
}
