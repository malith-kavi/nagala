<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const METHODS = [
        'cash' => 'Cash',
        'card' => 'Card',
        'bank_transfer' => 'Bank transfer',
    ];

    protected $fillable = ['method', 'amount', 'tendered', 'reference', 'is_advance', 'user_id'];

    protected $appends = ['change'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'tendered' => 'integer', 'is_advance' => 'boolean'];
    }

    public function getChangeAttribute(): int
    {
        return $this->tendered ? max(0, $this->tendered - $this->amount) : 0;
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
