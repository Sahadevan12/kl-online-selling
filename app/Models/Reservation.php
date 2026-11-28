<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tickets kept aside for a customer who phoned. They stay held until
 * expires_at, then go back to stock unless converted into a sale.
 */
class Reservation extends Model
{
    protected $fillable = [
        'customer_id', 'draw_id', 'status', 'expires_at', 'converted_sale_id',
        'created_by', 'notes', 'total_amount', 'ticket_count',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'expires_at' => 'datetime',
            'total_amount' => 'decimal:2',
            'ticket_count' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'converted_sale_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', ReservationStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === ReservationStatus::Active && $this->expires_at->isFuture();
    }
}
