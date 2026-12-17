<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StripeRefund extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'stripe_refund_id';

    protected $guarded = [];

    protected $casts = ['requested_at' => 'immutable_datetime', 'refunded_at' => 'immutable_datetime'];
}
