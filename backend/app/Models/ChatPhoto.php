<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;

final class ChatPhoto extends Model
{
    protected $primaryKey = 'message_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $hidden = ['content'];

    public function privateResponse(): Response
    {
        return response(base64_decode($this->content), 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
