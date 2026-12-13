<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change to a till item's stock count: positive adds stock, negative takes it away. */
class PosStockMovement extends Model
{
    /** The count was set or corrected on the item form. */
    public const TYPE_ADJUST = 'adjust';
    /** Sold on a bill or added to a room folio. */
    public const TYPE_SALE = 'sale';
    /** Put back when its bill was voided or its folio line removed. */
    public const TYPE_RETURN = 'return';

    protected $fillable = ['pos_item_id', 'type', 'quantity', 'bill_id', 'bill_item_id', 'user_id'];

    protected function casts(): array
    {
        return ['pos_item_id' => 'integer', 'quantity' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PosItem::class, 'pos_item_id');
    }
}
