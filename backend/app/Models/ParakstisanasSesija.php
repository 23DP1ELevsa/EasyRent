<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class ParakstisanasSesija extends Model
{
    protected $table = 'parakstisanas_sesija';

    protected $primaryKey = 'meginajums_id';

    public $timestamps = false;

    protected $visible = ['metode', 'loma', 'statuss'];

    protected $casts = [
        'is_demo' => 'boolean', 'piekrita' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime', 'pabeigts' => 'immutable_datetime',
    ];

    public function expired(): bool
    {
        return $this->statuss === 'pending' && $this->expires_at->lte(now());
    }

    public function finish(string $status): void
    {
        $this->statuss = $status;
        $this->kods = null;
        $this->pabeigts = $status === 'expired' ? $this->expires_at : now();
        $this->saveOrFail();
    }

    public static function expireDue(): int
    {
        return self::where('is_demo', true)->where('statuss', 'pending')->where('expires_at', '<=', now())
            ->update(['statuss' => 'expired', 'kods' => null, 'pabeigts' => DB::raw('expires_at')]);
    }
}
