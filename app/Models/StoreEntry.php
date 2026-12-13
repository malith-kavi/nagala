<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One raw stock purchase. Entries are permanent: the store only adds stock, it never edits or removes it. */
class StoreEntry extends Model
{
    protected $fillable = ['store_item_id', 'quantity', 'cost', 'purchased_on', 'supplier', 'note', 'user_id'];

    protected function casts(): array
    {
        return [
            'store_item_id' => 'integer',
            'quantity' => 'float',
            'cost' => 'integer',
            'purchased_on' => 'date:Y-m-d',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
