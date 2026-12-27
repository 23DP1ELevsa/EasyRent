<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ContentPage extends Model
{
    protected $fillable = ['slug', 'legal', 'translations', 'draft_revision'];

    protected $casts = ['legal' => 'boolean', 'translations' => 'array', 'draft_revision' => 'integer'];

    public function versions(): HasMany
    {
        return $this->hasMany(ContentPageVersion::class);
    }

    public function latestPublication(): HasOne
    {
        return $this->hasOne(ContentPageVersion::class)->ofMany('number', 'max');
    }

    public function publish(): ContentPageVersion
    {
        return $this->versions()->create([
            'number' => ($this->latestPublication?->number ?? 0) + 1,
            'draft_revision' => $this->draft_revision,
            'translations' => $this->translations,
            'published_at' => now(),
        ]);
    }
}
