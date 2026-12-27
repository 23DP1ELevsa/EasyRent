<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ChatConversation extends Model
{
    public $timestamps = false;

    protected $casts = [
        'last_activity_at' => 'immutable_datetime',
        'awaiting_reply_since' => 'immutable_datetime',
    ];

    public function scopeForParticipant(Builder $query, Persona $person): void
    {
        $column = match ($person->loma) {
            'klients' => 'client_id',
            'pakalpojumu_sniedzejs' => 'provider_id',
            default => abort(404),
        };
        $query->where($column, $person->getKey());
    }

    public function archiveColumn(Persona $person): string
    {
        return $person->loma === 'klients' ? 'client_archived_at' : 'provider_archived_at';
    }

    public function counterpartyId(Persona $person): int
    {
        return $person->loma === 'klients' ? $this->provider_id : $this->client_id;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'client_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'provider_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Transportlidzeklis::class, 'vehicle_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Rezervacija::class, 'reservation_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    public function lastMessage(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'last_message_id');
    }
}
