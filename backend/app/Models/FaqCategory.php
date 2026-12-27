<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FaqCategory extends Model
{
    protected $fillable = ['seed_key', 'titles', 'sort_order'];

    protected $hidden = ['seed_key'];

    protected $casts = ['titles' => 'array', 'sort_order' => 'integer'];

    public function entries(): HasMany
    {
        return $this->hasMany(FaqEntry::class, 'category_id')->orderBy('sort_order')->orderBy('id');
    }
}
