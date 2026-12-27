<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Rezervacija extends Model
{
    protected $table = 'rezervacija';
    protected $primaryKey = 'rezervacija_id';

    protected $hidden = ['insurance_snapshot'];

    protected $fillable = [
        'klients_id',
        'transportlidzeklis_id',
        'sakuma_laiks',
        'beigu_laiks',
        'rezervacijas_datums',
        'izveides_datums',
        'kopa_summa',
        'maksajuma_datums',
        'apmaksas_statuss',
        'transporta_snapshot',
        'pricing_snapshot',
        'expires_at',
        'return_required',
    ];

    protected $casts = [
        'sakuma_laiks' => 'datetime',
        'faktiskais_sakums' => 'immutable_datetime',
        'returned_at' => 'immutable_datetime',
        'no_show_reported_at' => 'immutable_datetime',
        'no_show_closed_at' => 'immutable_datetime',
        'return_signed_at' => 'immutable_datetime',
        'return_required' => 'boolean',
        'beigu_laiks' => 'datetime',
        'rezervacijas_datums' => 'date',
        'izveides_datums' => 'datetime',
        'maksajuma_datums' => 'date',
        'kopa_summa' => 'decimal:2',
        'transporta_snapshot' => 'array',
        'pricing_snapshot' => 'array',
        'expires_at' => 'immutable_datetime',
        'expired_at' => 'immutable_datetime',
        'cancelled_at' => 'immutable_datetime',
    ];

    // The existing ENUM describes payment. Derive the booking state so a late
    // scheduler can never make an expired hold payable or block availability.
    public function getReservationStatusAttribute(): string
    {
        return match (true) {
            $this->no_show_closed_at !== null => 'no_show',
            $this->no_show_reported_at !== null => 'no_show_pending',
            $this->cancelled_at !== null => 'cancelled',
            $this->apmaksas_statuss === 'apmaksata' => 'confirmed',
            $this->expired_at !== null || ($this->expires_at ?? $this->sakuma_laiks) <= now() => 'expired',
            default => 'pending_payment',
        };
    }

    public function requiresReturn(): bool
    {
        return $this->return_required || $this->faktiskais_sakums !== null;
    }

    public function scopeSuccessfullyCompleted(Builder $query): void
    {
        $query->where('apmaksas_statuss', 'apmaksata')
            ->whereNotNull('returned_at')->whereNotNull('return_signed_at')
            ->whereNull(['cancelled_at', 'expired_at', 'no_show_reported_at', 'no_show_closed_at']);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Atsauksme::class, 'rezervacija_id');
    }

    public function canExportCalendar(): bool
    {
        return $this->reservation_status === 'confirmed' && ! $this->expired_at
            && ! $this->returned_at && ! $this->return_signed_at && $this->beigu_laiks->isFuture();
    }

    public function beforeHandover(): bool
    {
        // Legacy bookings without handover tracking cannot prove possession after pickup.
        return ! $this->faktiskais_sakums && ! $this->returned_at && ! $this->return_signed_at
            && ! $this->no_show_reported_at && ! $this->no_show_closed_at
            && ($this->return_required || $this->sakuma_laiks->gt($this->cancelled_at ?? now()));
    }

    public function canCancelPaid(): bool
    {
        $payment = $this->maksajumi->first();

        return $this->reservation_status === 'confirmed' && $this->beforeHandover()
            && (! $this->claim || $this->claim->cancellationClosedWithoutRefund())
            && $payment?->is_test && $payment->statuss === 'apstiprinats' && ! $payment->refund_status
            && ($this->pricing_snapshot['total'] ?? null) === $payment->summa
            && (! $this->deposit || $this->deposit->statuss === 'paid');
    }

    public function occupiedUntil(): ?\Carbon\CarbonInterface
    {
        if ($this->returned_at) {
            return $this->returned_at;
        }

        return $this->faktiskais_sakums && $this->beigu_laiks <= now() ? null : $this->beigu_laiks;
    }

    /** Mirror occupiedUntil in SQL. Only overdue possession is open ended. */
    public function scopeOccupiedAfter(Builder $query, \Carbon\CarbonInterface $start): void
    {
        $query->whereNull('no_show_closed_at')->where(fn ($q) => $q->where('returned_at', '>', $start)
            ->orWhere(fn ($q) => $q->whereNull('returned_at')
                ->where(fn ($q) => $q->where('beigu_laiks', '>', $start)
                    ->orWhere(fn ($q) => $q->whereNotNull('faktiskais_sakums')->where('beigu_laiks', '<=', now())))));
    }

    public function scopeOutstanding(Builder $query): void
    {
        $query->whereNull('no_show_closed_at')->where(fn ($q) => $q->where('beigu_laiks', '>', now())
            ->orWhere(fn ($q) => $q->whereNotNull('faktiskais_sakums')->whereNull('return_signed_at')));
    }

    public function scopeUnsettled(Builder $query): void
    {
        $query->where('apmaksas_statuss', 'neapmaksata')
            ->whereNull('cancelled_at')->whereNull('expired_at');
    }

    public function scopePendingPayment(Builder $query): void
    {
        $now = now();
        $query->unsettled()->where(fn ($q) => $q->where('expires_at', '>', $now)
            ->orWhere(fn ($legacy) => $legacy->whereNull('expires_at')->where('sakuma_laiks', '>', $now)));
    }

    public function scopeBlocking(Builder $query): void
    {
        $query->whereNull('cancelled_at')->whereNull('no_show_closed_at')->visibleToProvider();
    }

    public function scopeVisibleToProvider(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('apmaksas_statuss', 'apmaksata')
            ->orWhere(fn ($hold) => $hold->pendingPayment())
            // Older, externally pending payments still require reconciliation.
            ->orWhere(fn ($legacy) => $legacy->unsettled()->whereNull('expires_at')
                ->whereHas('maksajumi', fn ($payments) => $payments->whereNull('is_test'))));
    }

    public function scopeDue(Builder $query): void
    {
        $now = now();
        $query->unsettled()->where(fn ($q) => $q->where('expires_at', '<=', $now)
            ->orWhere(fn ($legacy) => $legacy->whereNull('expires_at')->where('sakuma_laiks', '<=', $now)
                ->whereDoesntHave('maksajumi', fn ($payments) => $payments->whereNull('is_test'))));
    }

    public function expireIfDue(): int
    {
        return DB::transaction(function () {
            $count = static::whereKey($this->getKey())->due()
                ->update(['expired_at' => DB::raw('COALESCE(expires_at, sakuma_laiks)')]);
            if ($count) {
                DrosibasNauda::closeUnpaid($this->getKey());
            }

            return $count;
        });
    }

    public static function expireDue(): int
    {
        // Scan the expiry index without locks. Write by primary key, like pay
        // and cancel, and recheck the predicate after waiting for the row.
        $count = 0;
        foreach (static::due()->select('rezervacija_id')->lazyById(200) as $candidate) {
            $count += DB::transaction(fn () => $candidate->expireIfDue(), 3);
        }

        return $count;
    }

    public function ligums(): HasOne
    {
        return $this->hasOne(NomasLigums::class, 'rezervacija_id')
            ->select('rezervacija_id', 'numurs', 'versija', 'izveides_datums')->withExists('attempts');
    }

    public function deposit(): HasOne
    {
        return $this->hasOne(DrosibasNauda::class, 'rezervacija_id');
    }

    public function claim(): HasOne
    {
        return $this->hasOne(Pretenzija::class, 'rezervacija_id');
    }

    public function showDepositStatus(): void
    {
        // Do not wait for the expiry scheduler to display the end of an unpaid hold.
        if ($this->deposit?->statuss === 'awaiting_payment' && in_array($this->reservation_status, ['expired', 'cancelled'], true)) {
            $this->deposit->statuss = 'not_collected';
        }
        $this->setAttribute('deposit_status', $this->deposit?->statuss ?? 'not_required');
    }

    public function klients(): BelongsTo
    {
        return $this->belongsTo(Klients::class, 'klients_id', 'klients_id');
    }

    public function transportlidzeklis(): BelongsTo
    {
        return $this->belongsTo(Transportlidzeklis::class, 'transportlidzeklis_id', 'transportlidzeklis_id');
    }

    public function maksajumi(): HasMany
    {
        return $this->hasMany(Maksajums::class, 'rezervacija_id', 'rezervacija_id');
    }
}
