<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Photo of real paper tickets (one ticket or a whole set laid out),
 * stored under public/uploads/tickets and shown on the customer link.
 */
class TicketPhoto extends Model
{
    protected $fillable = ['draw_id', 'number', 'path', 'uploaded_by'];

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'photo_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function url(): string
    {
        return asset($this->path).'?v='.$this->updated_at?->timestamp;
    }
}
