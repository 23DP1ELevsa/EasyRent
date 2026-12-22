<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Maksajums extends Model
{
    protected $table = 'maksajums';

    protected $primaryKey = 'maksajums_id';

    protected $fillable = [
        'rezervacija_id',
        'summa',
        'statuss',
        'tranzakcijas_numurs',
        'rekins',
        'payment_method',
        'is_test',
        'stripe_status',
        'sync_after',
    ];

    protected $hidden = ['sync_token', 'sync_until', 'sync_after'];

    protected $casts = [
        'summa' => 'decimal:2',
        'is_test' => 'boolean',
        'paid_at' => 'immutable_datetime',
        'sync_until' => 'immutable_datetime',
    ];

    public function refunds(): HasMany
    {
        return $this->hasMany(StripeRefund::class, 'maksajums_id')->orderByDesc('requested_at');
    }

    public function rezervacija(): BelongsTo
    {
        return $this->belongsTo(Rezervacija::class, 'rezervacija_id', 'rezervacija_id');
    }
}
