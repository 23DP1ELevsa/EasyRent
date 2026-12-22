<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class NodosanasFoto extends Model
{
    protected $table = 'nodosanas_foto';

    protected $primaryKey = 'foto_id';

    public $timestamps = false;

    protected $visible = ['foto_id', 'sha256'];

    protected $casts = ['saturs' => 'encrypted'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Immutable photo'));
    }

    public function bytes(string $expected): string
    {
        $bytes = $this->saturs;
        abort_unless(hash_equals($expected, $this->sha256) && hash_equals($expected, hash('sha256', $bytes)), 409);

        return $bytes;
    }
}
