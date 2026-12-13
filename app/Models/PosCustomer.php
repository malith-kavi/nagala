<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosCustomer extends Model
{
    protected $fillable = ['name', 'phone', 'email', 'id_number', 'notes'];

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    /**
     * The customer's stays. Bookings don't store a customer, so they are matched on the phone number
     * (its last 9 digits, so 077 123 4567 and +94 77 123 4567 match), the email, or a bill made out
     * to the customer for the stay.
     */
    public function bookings(): Builder
    {
        return Booking::query()->where(function (Builder $q) {
            if ($digits = static::phoneKey($this->phone)) {
                $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE ?", ['%'.$digits]);
            }
            if ($this->email) {
                $q->orWhereRaw('LOWER(email) = ?', [mb_strtolower(trim($this->email))]);
            }
            $q->orWhereIn('id', Bill::where('pos_customer_id', $this->id)->whereNotNull('booking_id')->select('booking_id'));
        });
    }

    /** The last 9 digits of a phone number, or null when it is too short to match on safely. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 7 ? substr($digits, -9) : null;
    }
}
