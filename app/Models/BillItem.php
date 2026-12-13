<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillItem extends Model
{
    public const KIND_ITEM = 'item';
    public const KIND_ROOM = 'room';

    protected $fillable = ['pos_item_id', 'kind', 'description', 'unit_price', 'list_price', 'quantity', 'line_total'];

    protected function casts(): array
    {
        return ['unit_price' => 'integer', 'list_price' => 'integer', 'quantity' => 'integer', 'line_total' => 'integer'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PosItem::class, 'pos_item_id');
    }
}
