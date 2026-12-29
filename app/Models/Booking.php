<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class Booking extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_CHECKED_IN = 'checked_in';

    public const STATUS_CHECKED_OUT = 'checked_out';

    public const STATUSES = [
        self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_CHECKED_IN, self::STATUS_CHECKED_OUT, self::STATUS_CANCELLED,
    ];

    /** Statuses an admin may set by hand; checking in and out go through the POS so the folio is kept. */
    public const MANUAL_STATUSES = [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_CANCELLED];

    /** Statuses that hold a cottage unit. A checked-out stay frees it, even when the guest leaves early. */
    public const BLOCKING_STATUSES = [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_CHECKED_IN];

    /** Statuses that count as revenue from room bookings. */
    public const REVENUE_STATUSES = [self::STATUS_CONFIRMED, self::STATUS_CHECKED_IN, self::STATUS_CHECKED_OUT];

    public const SOURCE_LOCAL = 'local';

    public const SOURCE_BOOKING_COM = 'booking_com';

    /** Where a booking came from, which also decides its price: local rates are fixed, Booking.com rates are set per booking. */
    public const SOURCES = [self::SOURCE_LOCAL, self::SOURCE_BOOKING_COM];

    protected $fillable = [
        'reference', 'cottage_id', 'package_id', 'check_in', 'check_out', 'guests',
        'name', 'email', 'phone', 'notes', 'total_price', 'rate_per_night', 'status', 'source', 'external_reference',
        'group_id', 'discount_type', 'discount_value', 'discount_amount', 'usd_rate',
    ];

    protected $attributes = ['source' => self::SOURCE_LOCAL];

    protected $appends = ['nights'];

    protected function casts(): array
    {
        return [
            'check_in' => 'date:Y-m-d',
            'check_out' => 'date:Y-m-d',
            'guests' => 'integer',
            'total_price' => 'integer',
            'rate_per_night' => 'integer',
            'group_id' => 'integer',
            'discount_value' => 'integer',
            'discount_amount' => 'integer',
            'usd_rate' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            $booking->reference ??= static::generateReference();
        });
    }

    public static function generateReference(): string
    {
        do {
            $reference = 'NGL-'.Str::upper(Str::random(6));
        } while (static::where('reference', $reference)->exists());

        return $reference;
    }

    protected function nights(): Attribute
    {
        return Attribute::get(fn () => $this->check_in && $this->check_out
            ? (int) $this->check_in->diffInDays($this->check_out)
            : 0);
    }

    public function scopeBlocking(Builder $query): Builder
    {
        return $query->whereIn('status', self::BLOCKING_STATUSES);
    }

    public function scopeOverlapping(Builder $query, string $checkIn, string $checkOut): Builder
    {
        return $query->where('check_in', '<', $checkOut)->where('check_out', '>', $checkIn);
    }

    public function cottage(): BelongsTo
    {
        return $this->belongsTo(Cottage::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    /** The room bill opened at check-in, which collects the stay's charges until checkout. */
    public function folio(): HasOne
    {
        return $this->hasOne(Bill::class)->where('type', Bill::TYPE_ROOM)->where('status', '!=', Bill::STATUS_VOID);
    }

    /**
     * The booking that holds the room bill: the group's lead (its first booking) for a group, or
     * this booking on its own.
     */
    public function folioBooking(): Booking
    {
        if (! $this->group_id || $this->group_id === $this->id) {
            return $this;
        }

        return static::find($this->group_id) ?? $this;
    }

    /**
     * Ids of every booking sharing this booking's room bill.
     *
     * @return list<int>
     */
    public function groupIds(): array
    {
        return $this->group_id
            ? static::where('group_id', $this->group_id)->orderBy('id')->pluck('id')->all()
            : [$this->id];
    }

    /** Every booking sharing this booking's room bill, oldest first. */
    public function groupBookings(): Collection
    {
        return $this->group_id
            ? static::where('group_id', $this->group_id)->orderBy('id')->get()
            : new Collection([$this]);
    }

    /** The room bill this stay's charges go on: the group's, for a booking made with others. */
    public function billingFolio(): ?Bill
    {
        return $this->folioBooking()->folio;
    }

    /** The room price before the discount given when booking. */
    public function grossPrice(): int
    {
        return (int) $this->total_price + (int) $this->discount_amount;
    }

    /** Check-in time for this stay: the package's own, or the site-wide one. */
    public function checkInTime(): string
    {
        return $this->package?->checkInTime() ?? Setting::get('check_in_time');
    }

    /** Check-out time for this stay: the package's own, or the site-wide one. */
    public function checkOutTime(): string
    {
        return $this->package?->checkOutTime() ?? Setting::get('check_out_time');
    }
}
