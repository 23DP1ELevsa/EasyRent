<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class NodosanasAkts extends Model
{
    protected $table = 'nodosanas_akts';

    protected $primaryKey = 'rezervacija_id';

    public $incrementing = false;

    protected $visible = ['numurs', 'statuss', 'versija', 'redakcija'];

    protected $casts = ['apskate' => 'encrypted:array', 'versija' => 'integer', 'redakcija' => 'integer'];

    public function versijas(): HasMany
    {
        return $this->hasMany(NodosanasVersija::class, 'rezervacija_id');
    }

    public function foto(): HasMany
    {
        return $this->hasMany(NodosanasFoto::class, 'rezervacija_id');
    }

    public function vesture(): HasMany
    {
        return $this->hasMany(NodosanasDarbiba::class, 'rezervacija_id');
    }

    public function record(string $role, int $actor, string $event, array $changes): void
    {
        $this->redakcija++;
        $this->saveOrFail();
        $this->vesture()->forceCreate([
            'versija' => $this->versija, 'redakcija' => $this->redakcija,
            'persona_id' => $actor, 'loma' => $role, 'notikums' => $event,
            'izmainas' => $changes, 'laiks' => now(),
        ]);
    }

    protected static function booted(): void
    {
        self::updating(function (self $act) {
            if ($act->getOriginal('statuss') === 'completed') {
                throw new \LogicException('Completed handover');
            }
        });
    }
}
