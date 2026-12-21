<?php

namespace App\Models;

use App\Support\RentalPricing;
use Illuminate\Database\Eloquent\Model;

final class DokumentaParaksts extends Model
{
    protected $table = 'dokumenta_paraksts';

    protected $primaryKey = 'paraksts_id';

    public $timestamps = false;

    protected $visible = ['metode', 'loma', 'statuss', 'is_demo'];

    protected $casts = [
        'vards' => 'encrypted', 'uzvards' => 'encrypted', 'is_demo' => 'boolean',
        'parakstits' => 'immutable_datetime',
    ];

    public function details(): array
    {
        return [
            'role' => $this->loma,
            'name' => trim($this->vards.' '.$this->uzvards),
            'method' => $this->metode,
            'signed_at' => $this->parakstits->setTimezone(RentalPricing::ZONE)->format('d/m/y H:i'),
            'operation' => $this->operacija_id,
        ];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Immutable signature'));
        self::deleting(fn () => throw new \LogicException('Immutable signature'));
    }
}
