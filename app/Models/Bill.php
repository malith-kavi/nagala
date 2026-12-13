<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends Model
{
    public const TYPE_RESTAURANT = 'restaurant';
    public const TYPE_ROOM = 'room';

    /** Restaurant bill paid at the till, or a room folio paid at checkout. */
    public const STATUS_PAID = 'paid';
    /** Restaurant bill added to a staying guest's room, waiting for checkout. */
    public const STATUS_CHARGED = 'charged';
    /** Charged restaurant bill closed when the guest checked out. */
    public const STATUS_SETTLED = 'settled';
    /** Room folio of a guest still staying. */
    public const STATUS_OPEN = 'open';
    public const STATUS_VOID = 'void';

    public const STATUSES = [self::STATUS_PAID, self::STATUS_CHARGED, self::STATUS_SETTLED, self::STATUS_OPEN, self::STATUS_VOID];

    protected $fillable = [
        'type', 'status', 'booking_id', 'pos_customer_id', 'user_id', 'subtotal', 'discount_type',
        'discount_value', 'discount_amount', 'total', 'paid_amount', 'notes',
    ];

    protected $appends = ['balance'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'discount_value' => 'integer',
            'discount_amount' => 'integer',
            'total' => 'integer',
            'paid_amount' => 'integer',
            'voided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Bill $bill) {
            $prefix = $bill->type === self::TYPE_ROOM ? 'INV-' : 'B-';
            $bill->forceFill(['number' => $prefix.str_pad((string) $bill->id, 6, '0', STR_PAD_LEFT)])->saveQuietly();
        });
    }

    public function getBalanceAttribute(): int
    {
        return $this->status === self::STATUS_VOID ? 0 : max(0, $this->total - $this->paid_amount);
    }

    public function scopeNotVoid(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_VOID);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(PosCustomer::class, 'pos_customer_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /** Restaurant bills charged to this folio's stay and not yet settled or voided. */
    public function chargedBills(): HasMany
    {
        return $this->hasMany(Bill::class, 'booking_id', 'booking_id')
            ->where('type', self::TYPE_RESTAURANT)
            ->whereIn('status', [self::STATUS_CHARGED, self::STATUS_SETTLED]);
    }

    public static function discountFor(int $subtotal, ?string $type, int $value): int
    {
        return match ($type) {
            'percent' => (int) round($subtotal * min($value, 100) / 100),
            'amount' => min($value, $subtotal),
            default => 0,
        };
    }

    /**
     * Work out the totals from the lines, the stay's charged restaurant bills (for a folio),
     * the discount and the payments taken, and save them.
     */
    public function recalculate(): static
    {
        $subtotal = (int) $this->items()->sum('line_total');

        if ($this->type === self::TYPE_ROOM && $this->booking_id) {
            $subtotal += (int) static::query()
                ->where('booking_id', $this->booking_id)
                ->where('type', self::TYPE_RESTAURANT)
                ->whereIn('status', [self::STATUS_CHARGED, self::STATUS_SETTLED])
                ->sum('total');
        }

        $this->subtotal = $subtotal;
        $this->discount_amount = static::discountFor($subtotal, $this->discount_type, (int) $this->discount_value);
        $this->total = $subtotal - $this->discount_amount;
        $this->paid_amount = (int) $this->payments()->sum('amount');
        $this->save();

        return $this;
    }
}
