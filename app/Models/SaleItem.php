<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    protected $fillable = ['sale_id', 'ticket_id', 'set_type_id', 'series', 'number', 'line_group', 'price'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function setType(): BelongsTo
    {
        return $this->belongsTo(SetType::class);
    }
}
