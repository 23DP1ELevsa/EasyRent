<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NomasAtlaide extends Model
{
    public const LIMIT = 20;

    protected $table = 'nomas_atlaide';
    protected $fillable = ['minimum_hours', 'unit', 'percent'];
    protected $casts = ['minimum_hours' => 'integer', 'percent' => 'integer'];
    protected $visible = ['minimum', 'unit', 'percent'];
    protected $appends = ['minimum'];

    public function getMinimumAttribute(): int
    {
        return $this->unit === 'day' ? intdiv($this->minimum_hours, 24) : $this->minimum_hours;
    }
}
