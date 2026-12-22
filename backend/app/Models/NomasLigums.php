<?php

namespace App\Models;

use App\Support\RentalPricing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class NomasLigums extends Model
{
    protected $table = 'nomas_ligums';

    protected $primaryKey = 'rezervacija_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $visible = ['numurs', 'versija', 'datums', 'izveides_datums', 'signing'];

    protected $casts = ['saturs' => 'encrypted', 'izveides_datums' => 'immutable_datetime'];

    protected $appends = ['datums', 'signing'];

    public function getSigningAttribute(): bool
    {
        return \App\Signing\Signing::enabled() || (bool) $this->attempts_exists;
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ParakstisanasSesija::class, 'dokuments_id')
            ->where('dokumenta_tips', \App\Signing\RentalDocument::TYPE)->where('is_demo', true);
    }

    public function getDatumsAttribute(): string
    {
        return $this->izveides_datums->setTimezone(RentalPricing::ZONE)->format('d/m/y H:i');
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Immutable rental agreement'));
        self::deleting(fn () => throw new \LogicException('Immutable rental agreement'));
    }

    public function faili(): HasMany
    {
        return $this->hasMany(NomasLigumaPdf::class, 'rezervacija_id');
    }
}
