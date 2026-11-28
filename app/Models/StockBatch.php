<?php

namespace App\Models;

use App\Enums\StockEntryMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockBatch extends Model
{
    protected $fillable = ['draw_id', 'user_id', 'method', 'ticket_count', 'meta'];

    protected function casts(): array
    {
        return [
            'method' => StockEntryMethod::class,
            'ticket_count' => 'integer',
            'meta' => 'array',
        ];
    }

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }
}
