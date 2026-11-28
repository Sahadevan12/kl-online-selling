<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The owner's choice of series for a partial set type (e.g. which 6 series
 * form a "half set") on one lottery.
 */
class LotterySetSeries extends Model
{
    protected $table = 'lottery_set_series';

    protected $fillable = ['lottery_id', 'set_type_id', 'series'];

    protected function casts(): array
    {
        return ['series' => 'array'];
    }

    public function lottery(): BelongsTo
    {
        return $this->belongsTo(Lottery::class);
    }

    public function setType(): BelongsTo
    {
        return $this->belongsTo(SetType::class);
    }
}
