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
        'discount_value', 'discount_amount', 'service_charge_rate', 'service_charge_amount', 'total', 'paid_amount', 'usd_rate', 'notes',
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
            'usd_rate' => 'float',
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

    /** A discount on $amount: a percentage of it, or a fixed sum (never more than $amount). */
    public static function discountFor(int $amount, ?string $type, int $value): int
    {
        return match ($type) {
            'percent' => (int) round($amount * min($value, 100) / 100),
            'amount' => min($value, $amount),
            default => 0,
        };
    }

    /**
     * Work out the totals from the lines, the stay's charged restaurant bills (for a folio),
     * the service charge, the discount and the payments taken, and save them.
     *
     * Service charge is a percentage of the food, before any discount. On a folio it is worked
     * out on the menu items added to the room bill itself: the room charge and typed-in extras
     * carry none, and the restaurant bills charged to the room carry their own.
     *
     * The discount comes off last, from the amount with the service charge in it:
     * total = subtotal + service charge - discount.
     */
    public function recalculate(): static
    {
        $ownLines = (int) $this->items()->sum('line_total');
        // Service charge is for food: on a room bill, only the menu items added to it. The room
        // charge and typed-in extras (laundry, tours) carry none. A restaurant bill is all food.
        $chargeable = $this->type === self::TYPE_ROOM
            ? (int) $this->items()->whereNotNull('pos_item_id')->sum('line_total')
            : $ownLines;
        $subtotal = $ownLines;

        if ($this->type === self::TYPE_ROOM && $this->booking_id) {
            // A group's bill also takes what was charged to the other cottages booked with it.
            $subtotal += (int) static::query()
                ->whereIn('booking_id', $this->booking?->groupIds() ?? [$this->booking_id])
                ->where('type', self::TYPE_RESTAURANT)
                ->whereIn('status', [self::STATUS_CHARGED, self::STATUS_SETTLED])
                ->sum('total');
        }

        $this->subtotal = $subtotal;
        $this->service_charge_amount = static::serviceChargeFor($chargeable, (int) $this->service_charge_rate);
        $this->discount_amount = static::discountFor($subtotal + $this->service_charge_amount, $this->discount_type, (int) $this->discount_value);

        $this->total = $subtotal + $this->service_charge_amount - $this->discount_amount;
        $this->paid_amount = (int) $this->payments()->sum('amount');
        $this->save();

        return $this;
    }

    /**
     * The totals of a room bill as the guest sees them, with the charged restaurant bills taken
     * apart into their items: their subtotals, discounts and service charges join the folio's
     * own. They add up to the same total as the folio:
     * sum of charged totals = sum of their subtotals - discounts + service charges.
     *
     * @param  iterable<Bill>  $charged
     * @return array{subtotal: int, discount_amount: int, service_charge_amount: int, service_charge_rate: int, total: int, paid_amount: int, advance_amount: int, balance: int}
     */
    public function folioSummary(iterable $charged): array
    {
        $charged = collect($charged);
        $ownLines = (int) $this->items->sum('line_total');

        return [
            'subtotal' => $ownLines + (int) $charged->sum('subtotal'),
            'discount_amount' => (int) $this->discount_amount + (int) $charged->sum('discount_amount'),
            'service_charge_amount' => (int) $this->service_charge_amount + (int) $charged->sum('service_charge_amount'),
            'service_charge_rate' => max((int) $this->service_charge_rate, (int) $charged->max('service_charge_rate')),
            'total' => (int) $this->total,
            'paid_amount' => (int) $this->paid_amount,
            'advance_amount' => (int) $this->payments->where('is_advance', true)->sum('amount'),
            'balance' => $this->balance,
        ];
    }

    /** An amount in LKR in dollars at this bill's rate, or null when no rate was entered. */
    public function toUsd(int $lkr): ?float
    {
        return $this->usd_rate > 0 ? round($lkr / $this->usd_rate, 2) : null;
    }

    public static function serviceChargeFor(int $amount, int $rate): int
    {
        return $amount > 0 && $rate > 0 ? (int) round($amount * min($rate, 100) / 100) : 0;
    }
}
