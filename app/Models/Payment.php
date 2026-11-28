<?php

namespace App\Models;

use App\Enums\PaymentMethodType;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = ['sale_id', 'method', 'reference', 'amount', 'status', 'raw_payload', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethodType::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'raw_payload' => 'array',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
