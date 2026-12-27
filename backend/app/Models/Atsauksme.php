<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Atsauksme extends Model
{
    public const PUBLIC_AUTHOR_RELATIONS = [
        'klients:klients_id,persona_id',
        'klients.persona:persona_id,vards,uzvards',
    ];

    protected $table = 'atsauksme';
    protected $primaryKey = 'atsauksme_id';

    protected $hidden = ['rezervacija_id'];
    protected $fillable = [
        'rezervacija_id',
        'klients_id',
        'transportlidzeklis_id',
        'vertejums',
        'komentars',
        'datums',
    ];

    protected $casts = [
        'datums' => 'date',
        'moderation_hidden_at' => 'datetime',
    ];

    public function scopeVisible(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('moderation_hidden_at'));
    }

    public function scopeFromCompletedRental(Builder $query): void
    {
        $query->whereHas('reservation', fn (Builder $booking) => $booking->successfullyCompleted());
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Rezervacija::class, 'rezervacija_id');
    }

    public function klients(): BelongsTo
    {
        return $this->belongsTo(Klients::class, 'klients_id', 'klients_id');
    }

    public function transportlidzeklis(): BelongsTo
    {
        return $this->belongsTo(Transportlidzeklis::class, 'transportlidzeklis_id', 'transportlidzeklis_id');
    }
}
