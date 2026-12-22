<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NodosanasAkts extends Model
{
    protected $table = 'nodosanas_akts';

    protected $primaryKey = 'rezervacija_id';

    public $incrementing = false;

    protected $visible = ['numurs', 'statuss', 'versija', 'redakcija'];

    protected $casts = ['apskate' => 'encrypted:array', 'versija' => 'integer', 'redakcija' => 'integer'];

    protected const VERSIJA = NodosanasVersija::class;

    protected const FOTO = NodosanasFoto::class;

    protected const DARBIBA = NodosanasDarbiba::class;

    public function versijas(): HasMany
    {
        return $this->hasMany(static::VERSIJA, 'rezervacija_id');
    }

    public function foto(): HasMany
    {
        return $this->hasMany(static::FOTO, 'rezervacija_id');
    }

    public function vesture(): HasMany
    {
        return $this->hasMany(static::DARBIBA, 'rezervacija_id');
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
