<?php

namespace App\Models;

use App\Models\Concerns\HasCoverImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosItem extends Model
{
    use HasCoverImage;

    protected $fillable = ['pos_category_id', 'name', 'price', 'cover_image', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'is_active' => 'boolean', 'sort_order' => 'integer', 'pos_category_id' => 'integer'];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PosCategory::class, 'pos_category_id');
    }
}
