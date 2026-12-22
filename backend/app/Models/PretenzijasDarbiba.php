<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PretenzijasDarbiba extends Model
{
    public $timestamps = false;
    protected $table = 'pretenzijas_darbiba';
    protected $casts = ['created_at' => 'immutable_datetime', 'details' => 'encrypted:array'];

    public function evidence(): HasMany
    {
        return $this->hasMany(PretenzijasPieradijums::class, 'event_id');
    }
}
