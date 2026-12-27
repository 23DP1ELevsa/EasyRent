<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ChatPhoto extends Model
{
    protected $primaryKey = 'message_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $hidden = ['content'];
}
