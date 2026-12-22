<?php

namespace App\Models;

use App\Claims\RentalNotices;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Pretenzija extends Model
{
    protected $table = 'pretenzija';
    protected $primaryKey = 'rezervacija_id';
    public $incrementing = false;
    protected $hidden = ['refund_key', 'refund_started_at'];
    protected $casts = [
        'priority_at' => 'immutable_datetime', 'withdrawn_at' => 'immutable_datetime',
        'categories' => 'array', 'revision' => 'integer', 'amount_cents' => 'integer',
        'proposed_cents' => 'integer', 'awarded_cents' => 'integer', 'balance_cents' => 'integer',
        'refund_cents' => 'integer', 'refund_started_at' => 'immutable_datetime',
    ];

    public const STATES = ['waiting', 'partial', 'disputed', 'review', 'decided', 'settling', 'refund_failed', 'completed'];
    public const RESPONSE_HOURS = 48;

    public function rezervacija(): BelongsTo
    {
        return $this->belongsTo(Rezervacija::class, 'rezervacija_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(PretenzijasDarbiba::class, 'rezervacija_id')->orderBy('revision');
    }

    public function canReview(): bool
    {
        return in_array($this->statuss, ['partial', 'disputed'], true)
            || ($this->statuss === 'waiting' && ($this->priority_at || $this->created_at->copy()->addHours(self::RESPONSE_HOURS)->lte(now())));
    }

    public function combinedRefund(): bool
    {
        return in_array($this->kind, ['no_show', 'cancellation'], true);
    }

    public function cancellationClosedWithoutRefund(): bool
    {
        return $this->kind === 'cancellation' && $this->statuss === 'completed' && ! $this->refund_key;
    }

    // Called with the booking or payment locked. History is append-only.
    public function record(string $event, string $state, ?Persona $actor = null, array $details = [], array $files = []): void
    {
        $this->statuss = $state;
        if (! in_array($state, ['waiting', 'disputed', 'review'], true)) {
            $this->priority_at = null;
        }
        $this->revision++;
        $this->saveOrFail();
        $row = $this->history()->forceCreate([
            'revision' => $this->revision, 'event' => $event, 'statuss' => $state,
            'persona_id' => $actor?->getKey(), 'role' => $actor?->loma ?? 'system',
            'details' => $details, 'created_at' => now(),
        ]);
        foreach ($files as $file) {
            $row->evidence()->create(['mime_type' => $file->getMimeType(), 'content' => base64_encode($file->getContent())]);
        }
        if ($event !== 'settling') {
            if ($this->kind === 'cancellation' && $event === 'completed') {
                $event = 'cancel_refunded';
            }
            RentalNotices::parties($this->getKey(), $event, 'claim-'.$row->id, $actor?->getKey());
        }
    }
}
