<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A raw stock item the store buys, such as "Rice" in kg. Never deleted once used: deactivate it instead. */
class StoreItem extends Model
{
    protected $fillable = ['name', 'unit', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(StoreEntry::class);
    }
}
