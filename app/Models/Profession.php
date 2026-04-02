<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profession extends Model
{
    protected $fillable = ['name_ar', 'name_fr', 'name_en', 'slug'];

    public function workers(): HasMany
    {
        return $this->hasMany(Worker::class);
    }
}
