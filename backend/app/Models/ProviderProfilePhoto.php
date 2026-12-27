<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderProfilePhoto extends Model
{
    protected $primaryKey = 'sniedzejs_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['image'];
    protected $hidden = ['image'];
}
