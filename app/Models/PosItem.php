<?php

namespace App\Models;

use App\Models\Concerns\HasCoverImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosItem extends Model
{
    use HasCoverImage;

    // stock is changed only through moveStock(), so every change is recorded.
    protected $fillable = ['pos_category_id', 'name', 'price', 'track_stock', 'cover_image', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'track_stock' => 'boolean',
            'stock' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'pos_category_id' => 'integer',
        ];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PosCategory::class, 'pos_category_id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(PosStockMovement::class);
    }

    /**
     * Change the stock count by $change (negative takes stock away) and record why.
     * The count is changed in the database, so two tills selling at once both count.
     *
     * @param  array{bill_id?: ?int, bill_item_id?: ?int, user_id?: ?int}  $source
     */
    public function moveStock(int $change, string $type, array $source = []): void
    {
        if ($change === 0) {
            return;
        }

        static::whereKey($this->id)->increment('stock', $change);
        $this->stock = (int) static::whereKey($this->id)->value('stock');
        $this->syncOriginalAttribute('stock');

        $this->stockMovements()->create(['type' => $type, 'quantity' => $change, ...$source]);
    }
}
