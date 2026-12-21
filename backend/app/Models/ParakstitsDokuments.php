<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ParakstitsDokuments extends Model
{
    protected $table = 'parakstits_dokuments';

    protected $primaryKey = 'fails_id';

    public $timestamps = false;

    protected $visible = ['pdf_sha256'];

    protected $casts = ['saturs' => 'encrypted', 'is_demo' => 'boolean'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Immutable signed PDF'));
        self::deleting(fn () => throw new \LogicException('Immutable signed PDF'));
    }
}
