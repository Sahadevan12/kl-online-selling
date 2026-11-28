<?php

namespace App\Models;

use App\Enums\GatewayPaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GatewayPayment extends Model
{
    protected $fillable = [
        'provider', 'payment_id', 'order_id', 'amount', 'status', 'settlement_state', 'utr',
        'verification_level', 'last_event', 'checkout_url', 'user_id', 'draw_id', 'reservation_id', 'sale_id', 'raw',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => GatewayPaymentStatus::class,
            'verification_level' => 'integer',
            'raw' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function isReconciled(): bool
    {
        return $this->status === GatewayPaymentStatus::Reconciled || $this->settlement_state === 'RECONCILED';
    }
}
