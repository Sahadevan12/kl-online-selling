<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'notes'];

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** +91 98470 12345 */
    public function formattedPhone(): string
    {
        return '+91 '.substr($this->phone, 0, 5).' '.substr($this->phone, 5);
    }
}
