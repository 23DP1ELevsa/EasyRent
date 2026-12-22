<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class NodosanasDarbiba extends Model
{
    protected $table = 'nodosanas_darbiba';

    protected $primaryKey = 'darbiba_id';

    public $timestamps = false;

    protected $hidden = ['izmainas'];

    protected $casts = ['izmainas' => 'encrypted:array', 'laiks' => 'immutable_datetime'];
}
