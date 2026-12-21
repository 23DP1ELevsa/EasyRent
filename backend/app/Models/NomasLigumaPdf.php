<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class NomasLigumaPdf extends Model
{
    protected $table = 'nomas_liguma_pdf';

    protected $primaryKey = 'fails_id';

    public $timestamps = false;

    protected $fillable = ['valoda', 'saturs', 'sha256'];

    protected $hidden = ['saturs'];

    protected $casts = ['saturs' => 'encrypted'];
}
