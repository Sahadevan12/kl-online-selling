<?php

namespace App\Models;

use App\Enums\PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Enums\SaleStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class Sale extends Model
{
    protected $fillable = [
        'invoice_no', 'draw_id', 'customer_id', 'total_amount', 'payment_method', 'payment_status',
        'sold_by', 'status', 'paid_at', 'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'payment_method' => PaymentMethodType::class,
            'payment_status' => PaymentStatus::class,
            'status' => SaleStatus::class,
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** Set when paid through the UPI gateway (YouPI). */
    public function gatewayPayment(): HasOne
    {
        return $this->hasOne(GatewayPayment::class);
    }

    public function scopeCompleted(Builder $query): void
    {
        $query->where('status', SaleStatus::Completed->value);
    }

    public function isCancelled(): bool
    {
        return $this->status === SaleStatus::Cancelled;
    }

    public function ticketCount(): int
    {
        return $this->relationLoaded('items') ? $this->items->count() : $this->items()->count();
    }

    /**
     * Receipt lines: tickets sold together as a set appear as one line.
     *
     * @return Collection<int, array{set_type: string, number: string, series: list<string>, count: int, amount: string, is_set: bool}>
     */
    public function receiptLines(): Collection
    {
        $this->loadMissing('items.setType');

        return $this->items
            ->groupBy(fn (SaleItem $item) => $item->line_group ?? 'item-'.$item->id)
            ->map(function (Collection $items) {
                /** @var SaleItem $first */
                $first = $items->first();
                $amount = $items->reduce(fn (string $sum, SaleItem $i) => bcadd($sum, (string) $i->price, 2), '0.00');

                return [
                    'set_type' => $first->setType?->name ?? ($items->count() > 1 ? 'Set' : 'Single'),
                    'number' => $first->number,
                    'series' => $items->pluck('series')->all(),
                    'count' => $items->count(),
                    'unit_price' => (string) $first->price,
                    'amount' => $amount,
                    'is_set' => $items->count() > 1,
                ];
            })
            ->values();
    }

    public static function seriesLabel(array $series): string
    {
        return count($series) > 4
            ? $series[0].'–'.$series[count($series) - 1].' ('.count($series).')'
            : implode(', ', $series);
    }
}
