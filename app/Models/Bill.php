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
        'discount_value', 'discount_amount', 'service_charge_rate', 'service_charge_amount', 'total', 'paid_amount', 'notes',
    ];

    protected $appends = ['balance'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'discount_value' => 'integer',
            'discount_amount' => 'integer',
            'service_charge_rate' => 'integer',
            'service_charge_amount' => 'integer',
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
     * the discount, the service charge and the payments taken, and save them.
     *
     * Service charge is a percentage of what is left after the discount. On a folio it is worked
     * out on the room's own lines only: the restaurant bills charged to the room carry their own.
     */
    public function recalculate(): static
    {
        $ownLines = (int) $this->items()->sum('line_total');
        $subtotal = $ownLines;

        if ($this->type === self::TYPE_ROOM && $this->booking_id) {
            $subtotal += (int) static::query()
                ->where('booking_id', $this->booking_id)
                ->where('type', self::TYPE_RESTAURANT)
                ->whereIn('status', [self::STATUS_CHARGED, self::STATUS_SETTLED])
                ->sum('total');
        }

        $this->subtotal = $subtotal;
        $this->discount_amount = static::discountFor($subtotal, $this->discount_type, (int) $this->discount_value);

        // The share of the discount that falls on the bill's own lines.
        $ownDiscount = $subtotal > 0 ? (int) round($this->discount_amount * $ownLines / $subtotal) : 0;
        $this->service_charge_amount = static::serviceChargeFor($ownLines - $ownDiscount, (int) $this->service_charge_rate);

        $this->total = $subtotal - $this->discount_amount + $this->service_charge_amount;
        $this->paid_amount = (int) $this->payments()->sum('amount');
        $this->save();

        return $this;
    }

    public static function serviceChargeFor(int $amount, int $rate): int
    {
        return $amount > 0 && $rate > 0 ? (int) round($amount * min($rate, 100) / 100) : 0;
    }
}
