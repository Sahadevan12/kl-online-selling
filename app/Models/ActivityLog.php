<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'meta', 'ip_address'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** "sale.cancelled" → "Sale cancelled" */
    public function label(): string
    {
        return ucfirst(str_replace(['.', '_'], ' ', $this->action));
    }

    /** Badge colour by area. */
    public function color(): string
    {
        return match (explode('.', $this->action)[0]) {
            'sale' => str_ends_with($this->action, 'cancelled') ? 'red' : 'green',
            'stock' => 'blue',
            'draw' => 'amber',
            'reservation' => 'violet',
            default => 'slate',
        };
    }

    /** Link to the subject, where there is a screen for it. */
    public function subjectUrl(): ?string
    {
        if (! $this->subject_id) {
            return null;
        }

        return match ($this->subject_type) {
            'sale' => route('sales.show', $this->subject_id),
            'draw' => route('stock.index', ['draw' => $this->subject_id]),
            'reservation' => route('reservations.index', ['status' => 'all', 'highlight' => $this->subject_id]),
            'user' => route('users.index'),
            default => null,
        };
    }

    /**
     * Short "key: value" pairs for scalar meta; nested data stays in the
     * expandable JSON view.
     *
     * @return array<string, string>
     */
    public function metaSummary(): array
    {
        $out = [];
        foreach ($this->meta ?? [] as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $out[str_replace('_', ' ', (string) $key)] = is_bool($value) ? ($value ? 'yes' : 'no') : (string) ($value ?? '—');
            }
        }

        return array_slice($out, 0, 6, true);
    }
}
