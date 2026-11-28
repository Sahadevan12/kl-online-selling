<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Key/value shop settings. Read through App\Services\SettingsService (cached),
 * not directly.
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];
}
