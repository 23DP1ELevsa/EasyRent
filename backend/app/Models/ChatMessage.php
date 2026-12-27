<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class ChatMessage extends Model
{
    public const UPDATED_AT = null;

    protected $casts = ['read_at' => 'immutable_datetime'];

    public function scopeIncoming(Builder $query, Persona $person): void
    {
        $query->where('recipient_id', $person->getKey());
    }

    public function scopeWithPhoto(Builder $query): void
    {
        $query->withExists('photo');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'sender_id')->withTrashed();
    }

    public function photo(): HasOne
    {
        return $this->hasOne(ChatPhoto::class, 'message_id');
    }
}
