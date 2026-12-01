<?php

namespace App\Models;

use App\Enums\CustomerRequestStatus;
use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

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

    protected $hidden = ['lookup_key'];

    protected static function booted(): void
    {
        static::creating(function (CustomerRequest $request) {
            $request->lookup_key ??= Str::lower(Str::random(24));
        });
    }

    /** What the customer sees under "My Bookings". */
    public function publicStatus(): array
    {
        $reservation = $this->reservation;
        [$state, $label, $note] = match (true) {
            $reservation?->status === ReservationStatus::Converted => ['done', 'Collected', 'Paid and collected at the shop.'],
            $this->status === CustomerRequestStatus::Reserved && $reservation?->status === ReservationStatus::Active => ['reserved', 'Reserved', 'Kept for you until '.$reservation->expires_at->format('d M, h:i A').'. Pay and collect at the shop.'],
            $this->status === CustomerRequestStatus::Reserved => ['closed', 'Released', 'The reservation ended and the tickets went back to stock.'],
            $this->status === CustomerRequestStatus::New => ['waiting', 'Waiting', 'The shop will confirm on WhatsApp.'],
            $this->status === CustomerRequestStatus::Declined => ['closed', 'Not available', $this->staff_note ?: 'The shop could not keep these tickets.'],
            default => ['closed', 'Expired', 'Not confirmed before the sale closed.'],
        };

        return [
            'id' => $this->id,
            'state' => $state,
            'label' => $label,
            'note' => $note,
            'lottery' => $this->draw?->lottery?->name.' '.$this->draw?->draw_number,
            'draw_date' => $this->draw?->draw_date?->format('d M Y'),
            'items' => collect($this->items)->map(fn ($l) => $l['tickets'] === 1 ? "{$l['series'][0]} {$l['number']}" : "{$l['set_type']} {$l['number']}")->all(),
            'tickets' => $this->ticket_count,
            'total' => inr($this->total_amount),
            'created' => $this->created_at->format('d M, h:i A'),
            'photos' => $state === 'closed' ? [] : $this->photoUrls(),
        ];
    }

    /** @return list<string> photos of the requested tickets, if the shop took them */
    public function photoUrls(): array
    {
        return collect($this->items)
            ->flatMap(fn (array $line) => Ticket::query()
                ->where('draw_id', $this->draw_id)
                ->where('number', $line['number'])
                ->whereIn('series', $line['series'])
                ->whereNotNull('photo_id')
                ->with('photo:id,path,updated_at')
                ->get(['photo_id'])
                ->map(fn (Ticket $t) => $t->photo?->url()))
            ->filter()
            ->unique()
            ->take(12)
            ->values()
            ->all();
    }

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
