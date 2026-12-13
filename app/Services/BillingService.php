<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\Booking;
use App\Models\PosItem;
use App\Models\PosStockMovement;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to bills and payments goes through here, each in one transaction, so totals,
 * folio balances and booking statuses never disagree.
 */
class BillingService
{
    /**
     * Ring up a restaurant sale. Either $payments cover the total, or $chargeTo names a checked-in
     * booking whose folio takes the bill.
     *
     * @param  list<array{id: int, quantity: int, price?: ?int}>  $cart
     * @param  list<array{method: string, amount: int, tendered?: ?int, reference?: ?string}>  $payments
     */
    public function createRestaurantBill(
        User $user,
        array $cart,
        ?int $customerId = null,
        ?string $discountType = null,
        int $discountValue = 0,
        array $payments = [],
        ?Booking $chargeTo = null,
        ?string $notes = null,
    ): Bill {
        return DB::transaction(function () use ($user, $cart, $customerId, $discountType, $discountValue, $payments, $chargeTo, $notes) {
            if ($chargeTo) {
                $chargeTo = Booking::whereKey($chargeTo->id)->lockForUpdate()->first();
                if ($chargeTo->status !== Booking::STATUS_CHECKED_IN) {
                    throw ValidationException::withMessages(['booking_id' => 'Only guests who are checked in can have bills charged to their room.']);
                }
            }

            $bill = Bill::create([
                'type' => Bill::TYPE_RESTAURANT,
                'status' => $chargeTo ? Bill::STATUS_CHARGED : Bill::STATUS_PAID,
                'booking_id' => $chargeTo?->id,
                'pos_customer_id' => $customerId,
                'user_id' => $user->id,
                'discount_type' => $discountValue > 0 ? $discountType : null,
                'discount_value' => $discountValue > 0 ? $discountValue : 0,
                'service_charge_rate' => Setting::serviceChargeRate(),
                'notes' => $notes,
            ]);

            $this->addCartLines($bill, $cart);
            $bill->recalculate();

            if (! $chargeTo) {
                $this->recordPayments($bill, $user, $payments, exact: true);
                $bill->recalculate();
            } else {
                $chargeTo->folio?->recalculate();
            }

            return $bill;
        });
    }

    /** Check a confirmed booking in and open its folio with the room charge. */
    public function checkIn(Booking $booking, User $user): Bill
    {
        return DB::transaction(function () use ($booking, $user) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();

            if ($booking->status !== Booking::STATUS_CONFIRMED) {
                throw ValidationException::withMessages(['booking' => 'Only confirmed bookings can be checked in.']);
            }
            if ($booking->check_in->isAfter(today())) {
                throw ValidationException::withMessages(['booking' => 'This booking starts on '.$booking->check_in->format('j M Y').' and cannot be checked in yet.']);
            }

            $booking->update(['status' => Booking::STATUS_CHECKED_IN]);

            $folio = $booking->folio ?? Bill::create([
                'type' => Bill::TYPE_ROOM,
                'status' => Bill::STATUS_OPEN,
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'service_charge_rate' => Setting::serviceChargeRate(),
            ]);

            if (! $folio->items()->where('kind', BillItem::KIND_ROOM)->exists()) {
                $booking->loadMissing('cottage', 'package');
                $nights = $booking->nights;
                $label = ($booking->package?->name ?? $booking->cottage?->name ?? 'Room').' · '.$nights.' '.($nights === 1 ? 'night' : 'nights')
                    .' ('.$booking->check_in->format('j M').' – '.$booking->check_out->format('j M').')';

                $folio->items()->create([
                    'kind' => BillItem::KIND_ROOM,
                    'description' => $label,
                    'unit_price' => $booking->total_price,
                    'quantity' => 1,
                    'line_total' => $booking->total_price,
                ]);
            }

            // Bills charged before a re-check-in, if any, are already linked by booking_id.
            return $folio->recalculate();
        });
    }

    /** @param list<array{id: int, quantity: int, price?: ?int}> $cart */
    public function addFolioItems(Bill $folio, array $cart): Bill
    {
        return DB::transaction(function () use ($folio, $cart) {
            $this->ensureOpenFolio($folio);
            $this->addCartLines($folio, $cart);

            return $folio->recalculate();
        });
    }

    public function removeFolioItem(Bill $folio, BillItem $line): Bill
    {
        return DB::transaction(function () use ($folio, $line) {
            $this->ensureOpenFolio($folio);
            abort_unless($line->bill_id === $folio->id, 404);
            if ($line->kind === BillItem::KIND_ROOM) {
                throw ValidationException::withMessages(['line' => 'The room charge cannot be removed.']);
            }
            $this->returnStock(PosStockMovement::query()->where('bill_item_id', $line->id), $folio->id);
            $line->delete();

            return $folio->recalculate();
        });
    }

    public function setDiscount(Bill $folio, ?string $type, int $value): Bill
    {
        return DB::transaction(function () use ($folio, $type, $value) {
            $this->ensureOpenFolio($folio);
            $folio->discount_type = $value > 0 ? $type : null;
            $folio->discount_value = $value > 0 ? $value : 0;

            $folio->recalculate();
            if ($folio->paid_amount > $folio->total) {
                throw ValidationException::withMessages(['discount_value' => 'That discount would make the bill less than what has already been paid.']);
            }

            return $folio;
        });
    }

    /**
     * Take one or more payments towards a folio: an advance, or the balance at checkout.
     *
     * @param  list<array{method: string, amount: int, tendered?: ?int, reference?: ?string}>  $payments
     */
    public function addFolioPayments(Bill $folio, User $user, array $payments): Bill
    {
        return DB::transaction(function () use ($folio, $user, $payments) {
            $this->ensureOpenFolio($folio);
            $folio->recalculate();
            $this->recordPayments($folio, $user, $payments, exact: false);

            return $folio->recalculate();
        });
    }

    /** Close the folio once it is paid in full, settle the charged bills and free the cottage. */
    public function checkOut(Booking $booking): Bill
    {
        return DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();

            if ($booking->status !== Booking::STATUS_CHECKED_IN) {
                throw ValidationException::withMessages(['booking' => 'Only checked-in guests can be checked out.']);
            }

            $folio = $booking->folio;
            if (! $folio) {
                throw ValidationException::withMessages(['booking' => 'This stay has no folio.']);
            }

            $folio->recalculate();
            if ($folio->balance > 0) {
                throw ValidationException::withMessages(['booking' => 'Collect the balance of LKR '.number_format($folio->balance).' before checking out.']);
            }

            Bill::where('booking_id', $booking->id)
                ->where('type', Bill::TYPE_RESTAURANT)
                ->where('status', Bill::STATUS_CHARGED)
                ->update(['status' => Bill::STATUS_SETTLED]);

            $folio->update(['status' => Bill::STATUS_PAID]);
            $booking->update(['status' => Booking::STATUS_CHECKED_OUT]);

            return $folio;
        });
    }

    public function void(Bill $bill, User $admin, string $reason): Bill
    {
        return DB::transaction(function () use ($bill, $admin, $reason) {
            $bill = Bill::whereKey($bill->id)->lockForUpdate()->first();

            if ($bill->status === Bill::STATUS_VOID) {
                throw ValidationException::withMessages(['reason' => 'This bill is already void.']);
            }
            if ($bill->status === Bill::STATUS_SETTLED) {
                throw ValidationException::withMessages(['reason' => 'This bill was settled at checkout and can no longer be voided.']);
            }
            if ($bill->type === Bill::TYPE_ROOM) {
                // A folio is tied to the stay: correct it with its lines and discount instead.
                throw ValidationException::withMessages(['reason' => 'Room invoices cannot be voided. Remove lines or add a discount on the folio instead.']);
            }

            $bill->forceFill([
                'status' => Bill::STATUS_VOID,
                'void_reason' => $reason,
                'voided_by' => $admin->id,
                'voided_at' => now(),
            ])->save();

            $this->returnStock(PosStockMovement::query()->where('bill_id', $bill->id), $bill->id);

            if ($bill->type === Bill::TYPE_RESTAURANT && $bill->booking_id) {
                $bill->booking?->folio?->recalculate();
            }

            return $bill;
        });
    }

    /**
     * Lines are sold at the menu price unless the cashier set another price for that line. An
     * overridden line keeps the menu price beside it, so the bill shows what was changed.
     *
     * @param  list<array{id: int, quantity: int, price?: ?int}>  $cart
     */
    private function addCartLines(Bill $bill, array $cart): void
    {
        $items = PosItem::whereIn('id', array_map(fn ($l) => (int) $l['id'], $cart))->where('is_active', true)->get()->keyBy('id');

        // The same item at the same price is one line, however many times it was added.
        $lines = [];
        foreach ($cart as $line) {
            $item = $items->get((int) $line['id']);
            if (! $item) {
                throw ValidationException::withMessages(['cart' => 'An item in the order is no longer available. Remove it and try again.']);
            }

            $price = isset($line['price']) ? (int) $line['price'] : $item->price;
            $key = $item->id.':'.$price;
            $lines[$key] ??= ['item' => $item, 'price' => $price, 'quantity' => 0];
            $lines[$key]['quantity'] += (int) $line['quantity'];
        }

        foreach ($lines as ['item' => $item, 'price' => $price, 'quantity' => $quantity]) {
            $billItem = $bill->items()->create([
                'pos_item_id' => $item->id,
                'kind' => BillItem::KIND_ITEM,
                'description' => $item->name,
                'unit_price' => $price,
                'list_price' => $price === $item->price ? null : $item->price,
                'quantity' => $quantity,
                'line_total' => $price * $quantity,
            ]);

            // Items that keep a count are taken off it. A sale is never refused for want of stock.
            if ($item->track_stock) {
                $item->moveStock(-$quantity, PosStockMovement::TYPE_SALE, ['bill_id' => $bill->id, 'bill_item_id' => $billItem->id]);
            }
        }
    }

    /**
     * Put back the stock that the given movements took, item by item. Worked out from what was
     * recorded, so it is right even if an item has stopped keeping a count since.
     */
    private function returnStock(Builder $movements, int $billId): void
    {
        $taken = $movements->selectRaw('pos_item_id, sum(quantity) as net')->groupBy('pos_item_id')->pluck('net', 'pos_item_id');

        foreach (PosItem::whereIn('id', $taken->keys())->get() as $item) {
            $item->moveStock(-(int) $taken[$item->id], PosStockMovement::TYPE_RETURN, ['bill_id' => $billId]);
        }
    }

    /**
     * @param  list<array{method: string, amount: int, tendered?: ?int, reference?: ?string}>  $payments
     * @param  bool  $exact  The payments must add up to the balance exactly (a till sale), rather than at most it (an advance).
     */
    private function recordPayments(Bill $bill, User $user, array $payments, bool $exact): void
    {
        $payments = array_values(array_filter($payments, fn ($p) => (int) ($p['amount'] ?? 0) > 0));
        $sum = array_sum(array_map(fn ($p) => (int) $p['amount'], $payments));
        $due = $bill->total - $bill->paid_amount;

        if ($exact && $sum !== $due) {
            throw ValidationException::withMessages(['payments' => 'Payments add up to LKR '.number_format($sum).' but the bill is LKR '.number_format($due).'.']);
        }
        if (! $exact && ($sum === 0 || $sum > $due)) {
            throw ValidationException::withMessages(['payments' => $sum === 0
                ? 'Enter an amount to receive.'
                : 'Payments add up to LKR '.number_format($sum).', more than the balance of LKR '.number_format($due).'.']);
        }

        foreach ($payments as $payment) {
            $tendered = $payment['method'] === 'cash' && ! empty($payment['tendered']) ? (int) $payment['tendered'] : null;
            if ($tendered !== null && $tendered < (int) $payment['amount']) {
                throw ValidationException::withMessages(['payments' => 'Cash received is less than the cash amount.']);
            }

            $bill->payments()->create([
                'method' => $payment['method'],
                'amount' => (int) $payment['amount'],
                'tendered' => $tendered,
                'reference' => $payment['method'] === 'cash' ? null : ($payment['reference'] ?? null),
                'user_id' => $user->id,
            ]);
        }
    }

    private function ensureOpenFolio(Bill $folio): void
    {
        if ($folio->type !== Bill::TYPE_ROOM || $folio->status !== Bill::STATUS_OPEN) {
            throw ValidationException::withMessages(['folio' => 'This room bill is closed.']);
        }
    }
}
