<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DrosibasNaudasPieradijums extends Model
{
    public $timestamps = false;
    protected $table = 'drosibas_naudas_pieradijums';
    protected $fillable = ['mime_type', 'content'];
    protected $casts = ['content' => 'encrypted'];
    protected $hidden = ['content'];
}
