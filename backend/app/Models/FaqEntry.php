<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FaqEntry extends Model
{
    public const LOCALES = ['lv', 'ru', 'en'];

    public const LINKS = ['catalog', 'auth', 'identity', 'bookings', 'fleet', 'messages', 'support', 'invoice'];

    protected $fillable = ['seed_key', 'category_id', 'translations', 'link', 'sort_order', 'published'];

    protected $hidden = ['seed_key'];

    protected $casts = ['translations' => 'array', 'published' => 'boolean', 'sort_order' => 'integer', 'category_id' => 'integer'];
}
