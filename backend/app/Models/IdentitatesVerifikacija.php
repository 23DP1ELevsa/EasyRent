<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdentitatesVerifikacija extends Model
{
    protected $table = 'identitates_verifikacija';

    protected $primaryKey = 'verifikacija_id';

    // Only the owner endpoint adds an active challenge to this summary.
    protected $visible = ['method', 'status', 'verified_at', 'is_demo'];

    protected $appends = ['status'];

    protected $casts = ['is_demo' => 'boolean', 'expires_at' => 'datetime', 'verified_at' => 'datetime'];

    public function getStatusAttribute(): string
    {
        return $this->expired() ? 'failed' : $this->statuss;
    }

    public function expired(): bool
    {
        return $this->statuss === 'pending' && $this->expires_at->lte(now());
    }

    public function ownerSummary(): array
    {
        $summary = $this->toArray();
        if ($summary['status'] === 'pending') {
            $summary['server_time'] = now();
            $summary['expires_at'] = $this->expires_at;
        }

        return $summary;
    }

    public static function expireDue(): int
    {
        return static::where('is_demo', true)->where('statuss', 'pending')->where('expires_at', '<=', now())
            ->update(['statuss' => 'failed', 'failure_reason' => 'expired', 'challenge' => null]);
    }
}
