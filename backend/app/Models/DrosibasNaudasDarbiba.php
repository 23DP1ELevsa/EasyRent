<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DrosibasNaudasDarbiba extends Model
{
    public $timestamps = false;
    protected $table = 'drosibas_naudas_darbiba';
    protected $guarded = [];
    protected $hidden = ['persona_id'];
    protected $casts = ['created_at' => 'immutable_datetime', 'amount_cents' => 'integer'];
}
