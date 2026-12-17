<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeriodaBlokejums extends Model
{
    protected $table = 'perioda_blokejums';

    protected $fillable = ['sakuma_laiks', 'beigu_laiks', 'reason'];

    protected $hidden = ['reason'];

    protected $casts = ['sakuma_laiks' => 'immutable_datetime', 'beigu_laiks' => 'immutable_datetime'];
}
