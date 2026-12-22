<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class DrosibasNauda extends Model
{
    protected $table = 'drosibas_nauda';
    protected $primaryKey = 'rezervacija_id';
    public $incrementing = false;
    protected $fillable = ['amount_cents', 'terms', 'statuss'];
    protected $hidden = ['refund_key', 'refund_started_at'];
    protected $casts = [
        'amount_cents' => 'integer', 'requested_cents' => 'integer', 'retained_cents' => 'integer',
        'refunded_cents' => 'integer', 'refund_started_at' => 'immutable_datetime',
    ];

    public const STATES = ['awaiting_payment', 'paid', 'awaiting_return', 'refunding', 'refunded',
        'partially_refunded', 'requested', 'retained', 'disputed', 'refund_failed', 'not_collected'];

    public function rezervacija(): BelongsTo
    {
        return $this->belongsTo(Rezervacija::class, 'rezervacija_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(DrosibasNaudasDarbiba::class, 'rezervacija_id')->orderBy('id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(DrosibasNaudasPieradijums::class, 'rezervacija_id');
    }

    public function matchesPayment(Rezervacija $booking, ?Maksajums $payment): bool
    {
        return $booking->apmaksas_statuss === 'apmaksata' && $payment?->is_test && $payment->rekins
            && $payment->paid_at && $payment->stripe_charge_id && $payment->stripe_status === 'succeeded'
            && $payment->summa === $booking->kopa_summa && $payment->currency === 'eur'
            && $this->amount_cents === ($booking->pricing_snapshot['deposit_cents'] ?? null)
            && ! $this->refunded_cents && ! $payment->sync_until?->isFuture();
    }

    // Only call under the reservation/deposit lock. State and audit entry commit together.
    public function transition(string $state, ?Persona $actor = null, ?int $amount = null, ?string $reason = null, ?string $event = null): void
    {
        $changed = $state !== $this->statuss;
        $this->statuss = $state;
        $this->save();
        $row = $this->history()->create([
            'persona_id' => $actor?->getKey(), 'role' => $actor?->loma ?? 'system',
            'event' => $event ?? $state, 'amount_cents' => $amount, 'reason' => $reason,
            'stripe_refund_id' => $this->stripe_refund_id, 'created_at' => now(),
        ]);
        if ($changed && in_array($state, ['refunding', 'refunded', 'partially_refunded', 'refund_failed', 'retained'], true)) {
            \App\Claims\RentalNotices::parties($this->getKey(), 'deposit_'.$state, 'deposit-'.$row->id);
        }
    }

    public static function closeUnpaid(int $id): void
    {
        $deposit = self::where('statuss', 'awaiting_payment')->lockForUpdate()->find($id);
        $deposit?->transition('not_collected');
    }

    public static function reportError(int $id, string $code): void
    {
        DB::transaction(function () use ($id, $code) {
            $deposit = self::whereIn('statuss', ['awaiting_payment', 'refunding'])->lockForUpdate()->find($id);
            if ($deposit && $deposit->error_code !== $code) {
                $deposit->error_code = $code;
                $deposit->transition($deposit->statuss, event: $code);
            }
        });
    }
}
