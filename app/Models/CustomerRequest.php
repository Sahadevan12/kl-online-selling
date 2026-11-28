<?php

namespace App\Models;

use App\Enums\CustomerRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tickets a customer asked for on the shared stock link. Holds nothing:
 * staff reserve them (ReservationService) and the sale happens at the counter.
 *
 * @property list<array{set_type_id: int, set_type: string, number: string, series: list<string>, tickets: int}> $items
 */
class CustomerRequest extends Model
{
    protected $fillable = [
        'draw_id', 'name', 'phone', 'items', 'ticket_count', 'total_amount', 'status',
        'handled_by', 'handled_at', 'reservation_id', 'staff_note', 'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'ticket_count' => 'integer',
            'total_amount' => 'decimal:2',
            'status' => CustomerRequestStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', CustomerRequestStatus::New->value);
    }

    public function formattedPhone(): string
    {
        return '+91 '.substr($this->phone, 0, 5).' '.substr($this->phone, 5);
    }
}
