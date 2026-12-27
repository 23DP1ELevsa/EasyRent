<?php

namespace App\Models;

use App\Support\DrivingLicence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transportlidzeklis extends Model
{
    public const PUBLISHED = 'pieejams';
    public const UNPUBLISHED = 'neaktivs';
    public const DRAFT = 'draft';

    protected $table = 'transportlidzeklis';
    protected $primaryKey = 'transportlidzeklis_id';

    protected $hidden = ['insurance', 'draft_settings', 'views_count'];

    protected $fillable = [
        'sniedzejs_id',
        'veids_id',
        'marka',
        'modelis',
        'atrumkarba',
        'degvielas_veids',
        'dienas_nomas_cena',
        'hourly_rental_enabled',
        'hourly_price',
        'max_hourly_duration',
        'daily_pricing_type',
        'daily_return_time',
        'discounts_enabled',
        'deposit_cents',
        'deductible_cents',
        'deposit_terms',
        'papildu_tarifi',
        'blocked_dates',
        'adrese',
        'statuss',
        'registracijas_numurs',
        DrivingLicence::FIELD,
    ];

    protected $casts = [
        'dienas_nomas_cena' => 'decimal:2',
        'hourly_rental_enabled' => 'boolean',
        'hourly_price' => 'decimal:2',
        'max_hourly_duration' => 'integer',
        'discounts_enabled' => 'boolean',
        'deposit_cents' => 'integer',
        'deductible_cents' => 'integer',
        'papildu_tarifi' => 'array',
        'blocked_dates' => 'array',
        'archived_at' => 'datetime',
        'moderation_hidden_at' => 'datetime',
        'published_at' => 'datetime',
        'draft_settings' => 'array',
        'views_count' => 'integer',
    ];

    public function scopeListed(Builder $query): void
    {
        $query->where('statuss', '!=', self::DRAFT)->whereNull('archived_at')->whereNull('moderation_hidden_at')
            ->whereHas('sniedzejs.persona', fn ($persona) => $persona->whereDoesntHave('restrictions', fn ($restrictions) => $restrictions->blocking()));
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('statuss', self::PUBLISHED);
    }

    public function isPublished(): bool
    {
        return $this->statuss === self::PUBLISHED;
    }

    public function scopeWithPhotoSummary(Builder $query): void
    {
        $query->withCount('photos')->with([
            'primaryPhoto' => fn ($photo) => $photo->select(
                'transportlidzekla_foto.foto_id', 'transportlidzekla_foto.transportlidzeklis_id', 'transportlidzekla_foto.content_hash'
            ),
        ]);
    }

    public function bookingSnapshot(): array
    {
        return $this->only(['marka', 'modelis', 'atrumkarba', 'degvielas_veids'])
            + ['veids' => $this->veids?->nosaukums];
    }

    public function sniedzejs(): BelongsTo
    {
        return $this->belongsTo(PakalpojumuSniedzejs::class, 'sniedzejs_id', 'sniedzejs_id');
    }

    public function veids(): BelongsTo
    {
        return $this->belongsTo(TransportliedzieklsVeids::class, 'veids_id', 'veids_id');
    }

    public function rezervacijas(): HasMany
    {
        return $this->hasMany(Rezervacija::class, 'transportlidzeklis_id', 'transportlidzeklis_id');
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(NomasAtlaide::class, 'transportlidzeklis_id')->orderBy('minimum_hours');
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(PeriodaBlokejums::class, 'transportlidzeklis_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(TransportlidzeklaFoto::class, 'transportlidzeklis_id');
    }

    public function primaryPhoto(): HasOne
    {
        return $this->photos()->one()->ofMany(['position' => 'min', 'foto_id' => 'min']);
    }

    public function atsauksmes(): HasMany
    {
        return $this->hasMany(Atsauksme::class, 'transportlidzeklis_id', 'transportlidzeklis_id');
    }
}
