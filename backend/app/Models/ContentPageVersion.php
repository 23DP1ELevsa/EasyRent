<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentPageVersion extends Model
{
    public $timestamps = false;

    protected $fillable = ['number', 'draft_revision', 'translations', 'published_at'];

    protected $casts = ['number' => 'integer', 'draft_revision' => 'integer', 'translations' => 'array', 'published_at' => 'datetime'];
}
