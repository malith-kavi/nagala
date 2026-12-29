<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\Booking;
use App\Models\Payment;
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
     * @param  list<array{id?: ?int, name?: ?string, quantity: int, price?: ?int}>  $cart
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
        ?float $usdRate = null,
    ): Bill {
        return DB::transaction(function () use ($user, $cart, $customerId, $discountType, $discountValue, $payments, $chargeTo, $notes, $usdRate) {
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
                'usd_rate' => $usdRate > 0 ? $usdRate : null,
                'notes' => $notes,
            ]);

            $this->addCartLines($bill, $cart);
            $bill->recalculate();

            if (! $chargeTo) {
                $this->recordPayments($bill, $user, $payments, exact: true);
                $bill->recalculate();
            } else {
                $chargeTo->billingFolio()?->recalculate();
            }

            return $bill;
        });
    }

    /**
     * Check a confirmed booking in and open its folio with the room charge. A booking made with
     * others (several cottages for one guest) checks the whole group in, onto one folio with a
     * room line per cottage. An advance paid on arrival can be taken at the same time.
     *
     * @param  list<array{method: string, amount: int, tendered?: ?int, reference?: ?string}>  $payments
     */
    public function checkIn(Booking $booking, User $user, array $payments = []): Bill
    {
        return DB::transaction(function () use ($booking, $user, $payments) {
            $lead = Booking::whereKey($booking->folioBooking()->id)->lockForUpdate()->first();
            $members = Booking::whereIn('id', $lead->groupIds())->orderBy('id')->lockForUpdate()->get();

            foreach ($members as $member) {
                if ($member->status !== Booking::STATUS_CONFIRMED) {
                    throw ValidationException::withMessages(['booking' => 'Only confirmed bookings can be checked in.']);
                }
                if ($member->check_in->isAfter(today())) {
                    throw ValidationException::withMessages(['booking' => 'This booking starts on '.$member->check_in->format('j M Y').' and cannot be checked in yet.']);
                }
            }

            Booking::whereIn('id', $members->modelKeys())->update(['status' => Booking::STATUS_CHECKED_IN]);
            $lead->refresh();

            // An advance taken before arrival has already opened the folio.
            $folio = $this->folioFor($lead, $user);

            if (! $folio->items()->where('kind', BillItem::KIND_ROOM)->exists()) {
                $members->load('cottage', 'package');
                foreach ($members as $member) {
                    $nights = $member->nights;
                    $label = ($member->package?->name ?? $member->cottage?->name ?? 'Room').' · '.$nights.' '.($nights === 1 ? 'night' : 'nights')
                        .' ('.$member->check_in->format('j M').' – '.$member->check_out->format('j M').')';

                    $folio->items()->create([
                        'kind' => BillItem::KIND_ROOM,
                        'description' => $label,
                        'unit_price' => $member->total_price,
                        // The full price, when a discount was given on the booking.
                        'list_price' => $member->discount_amount > 0 ? $member->grossPrice() : null,
                        'quantity' => 1,
                        'line_total' => $member->total_price,
                    ]);
                }
            }

            // Bills charged before a re-check-in, if any, are already linked by booking_id.
            $folio->recalculate();

            if ($this->hasAmount($payments)) {
                $this->recordPayments($folio, $user, $payments, exact: false, advance: true);
                $folio->recalculate();
            }

            return $folio;
        });
    }

    /**
     * Take an advance on a stay: before arrival (a deposit, at most the room price of the whole
     * booking) or once checked in (at most the balance). Before arrival it opens the room bill
     * early, with no lines; check-in adds the room charge to it.
     *
     * @param  list<array{method: string, amount: int, tendered?: ?int, reference?: ?string}>  $payments
     */
    public function takeAdvance(Booking $booking, User $user, array $payments): Bill
    {
        return DB::transaction(function () use ($booking, $user, $payments) {
            $lead = Booking::whereKey($booking->folioBooking()->id)->lockForUpdate()->first();

            if (! in_array($lead->status, [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED, Booking::STATUS_CHECKED_IN], true)) {
                throw ValidationException::withMessages(['payments' => 'An advance can only be taken on a booking that is pending, confirmed or checked in.']);
            }

            $folio = $this->folioFor($lead, $user);
            $this->ensureOpenFolio($folio);
            $folio->recalculate();

            $due = $lead->status === Booking::STATUS_CHECKED_IN
                ? null
                : max(0, (int) Booking::whereIn('id', $lead->groupIds())->sum('total_price') - $folio->paid_amount);

            $this->recordPayments($folio, $user, $payments, exact: false, due: $due, advance: true);

            return $folio->recalculate();
        });
    }

    /**
     * Cancelling a booking that paid an advance: the advance is kept, as a line on the room bill
     * that closes it.
     */
    public function keepAdvanceOnCancel(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $folio = $booking->billingFolio();
            if (! $folio || $folio->status !== Bill::STATUS_OPEN || $folio->items()->where('kind', BillItem::KIND_ROOM)->exists()) {
                return;
            }

            $folio->recalculate();
            if ($folio->paid_amount === 0) {
                return;
            }

            $lead = $booking->folioBooking();
            $folio->items()->delete();
            $folio->items()->create([
                'kind' => BillItem::KIND_ITEM,
                'description' => 'Advance kept – booking '.$lead->reference.' cancelled',
                'unit_price' => $folio->paid_amount,
                'quantity' => 1,
                'line_total' => $folio->paid_amount,
            ]);
            // Kept as it is: no service charge on a kept advance.
            $folio->service_charge_rate = 0;
            $folio->recalculate();
            $folio->update(['status' => Bill::STATUS_PAID]);
        });
    }

    /** Restoring a cancelled booking puts its advance back as an advance, on a reopened room bill. */
    public function restoreAdvance(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $folio = $booking->billingFolio();
            if (! $folio || $folio->status !== Bill::STATUS_PAID || $folio->items()->where('kind', BillItem::KIND_ROOM)->exists()) {
                return;
            }

            $folio->items()->delete();
            $folio->service_charge_rate = Setting::serviceChargeRate();
            $folio->status = Bill::STATUS_OPEN;
            $folio->recalculate();
        });
    }

    /** @param list<array{id?: ?int, name?: ?string, quantity: int, price?: ?int}> $cart */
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
     * Take one or more payments towards a folio: an advance during the stay, or the balance at
     * checkout. An advance is labelled so on the bill.
     *
     * @param  list<array{method: string, amount: int, tendered?: ?int, reference?: ?string}>  $payments
     */
    public function addFolioPayments(Bill $folio, User $user, array $payments, bool $advance = false): Bill
    {
        return DB::transaction(function () use ($folio, $user, $payments, $advance) {
            $this->ensureOpenFolio($folio);
            $folio->recalculate();
            $this->recordPayments($folio, $user, $payments, exact: false, advance: $advance);

            return $folio->recalculate();
        });
    }

    /**
     * Correct a line on an open room bill: the room charge (its description and amount) or an
     * extra (its name, price and quantity). A menu item's stock follows its new quantity.
     *
     * @param  array{description: string, unit_price: int, quantity?: ?int}  $data
     */
    public function updateFolioLine(Bill $folio, BillItem $line, array $data): Bill
    {
        return DB::transaction(function () use ($folio, $line, $data) {
            $this->ensureOpenFolio($folio);
            abort_unless($line->bill_id === $folio->id, 404);

            $this->applyLineChange($line, $data, $folio->id);
            $folio->recalculate();
            $this->ensureNotBelowPaid($folio);

            return $folio;
        });
    }

    /**
     * Correct a menu item on a restaurant bill charged to this stay (a breakfast or dinner shown
     * on the room bill), then total that bill and the room bill again.
     *
     * @param  array{description: string, unit_price: int, quantity?: ?int}  $data
     */
    public function updateMealLine(Bill $folio, BillItem $line, array $data): Bill
    {
        return DB::transaction(function () use ($folio, $line, $data) {
            $bill = $this->chargedBillOf($folio, $line);

            $this->applyLineChange($line, $data, $bill->id);
            $bill->recalculate();
            $folio->recalculate();
            $this->ensureNotBelowPaid($folio);

            return $folio;
        });
    }

    /** Take a menu item off a charged restaurant bill. A bill left with no items is voided. */
    public function removeMealLine(Bill $folio, BillItem $line, User $user): Bill
    {
        return DB::transaction(function () use ($folio, $line, $user) {
            $bill = $this->chargedBillOf($folio, $line);

            $this->returnStock(PosStockMovement::query()->where('bill_item_id', $line->id), $bill->id);
            $line->delete();

            if (! $bill->items()->exists()) {
                $bill->forceFill([
                    'status' => Bill::STATUS_VOID,
                    'void_reason' => 'All items removed from the room bill',
                    'voided_by' => $user->id,
                    'voided_at' => now(),
                ])->save();
            } else {
                $bill->recalculate();
            }

            $folio->recalculate();
            $this->ensureNotBelowPaid($folio);

            return $folio;
        });
    }

    /**
     * Correct a payment taken on an open room bill: its method, amount or reference.
     *
     * @param  array{method: string, amount: int, reference?: ?string}  $data
     */
    public function updateFolioPayment(Bill $folio, Payment $payment, array $data): Bill
    {
        return DB::transaction(function () use ($folio, $payment, $data) {
            $this->ensureOpenFolio($folio);
            abort_unless($payment->bill_id === $folio->id, 404);

            $amount = (int) $data['amount'];
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter an amount, or remove the payment instead.']);
            }

            $folio->recalculate();
            $others = $folio->paid_amount - $payment->amount;
            // Before arrival the room charge is not on the bill yet: an advance may be up to the room price.
            $due = $folio->items()->where('kind', BillItem::KIND_ROOM)->exists()
                ? $folio->total
                : (int) Booking::whereIn('id', $folio->booking->groupIds())->sum('total_price');
            if ($others + $amount > $due) {
                throw ValidationException::withMessages(['amount' => 'Payments would add up to LKR '.number_format($others + $amount).', more than the bill of LKR '.number_format($due).'.']);
            }

            $cash = $data['method'] === 'cash';
            $payment->update([
                'method' => $data['method'],
                'amount' => $amount,
                // Cash received is kept only while it still covers the amount.
                'tendered' => $cash && $payment->tendered >= $amount ? $payment->tendered : null,
                'reference' => $cash ? null : ($data['reference'] ?? null),
            ]);

            return $folio->recalculate();
        });
    }

    public function removeFolioPayment(Bill $folio, Payment $payment): Bill
    {
        return DB::transaction(function () use ($folio, $payment) {
            $this->ensureOpenFolio($folio);
            abort_unless($payment->bill_id === $folio->id, 404);
            $payment->delete();

            return $folio->recalculate();
        });
    }

    /** The LKR to USD rate for showing a bill's total in dollars; null takes it off. */
    public function setUsdRate(Bill $bill, ?float $rate): Bill
    {
        if ($bill->status === Bill::STATUS_VOID) {
            throw ValidationException::withMessages(['usd_rate' => 'This bill is void.']);
        }
        $bill->update(['usd_rate' => $rate > 0 ? $rate : null]);

        return $bill;
    }

    /** Close the folio once it is paid in full, settle the charged bills and free the cottage. */
    public function checkOut(Booking $booking): Bill
    {
        return DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->folioBooking()->id)->lockForUpdate()->first();

            if ($booking->status !== Booking::STATUS_CHECKED_IN) {
                throw ValidationException::withMessages(['booking' => 'Only checked-in guests can be checked out.']);
            }
            $ids = $booking->groupIds();

            $folio = $booking->folio;
            if (! $folio) {
                throw ValidationException::withMessages(['booking' => 'This stay has no folio.']);
            }

            $folio->recalculate();
            if ($folio->balance > 0) {
                throw ValidationException::withMessages(['booking' => 'Collect the balance of LKR '.number_format($folio->balance).' before checking out.']);
            }

            Bill::whereIn('booking_id', $ids)
                ->where('type', Bill::TYPE_RESTAURANT)
                ->where('status', Bill::STATUS_CHARGED)
                ->update(['status' => Bill::STATUS_SETTLED]);

            $folio->update(['status' => Bill::STATUS_PAID]);
            // The whole group leaves together.
            Booking::whereIn('id', $ids)->where('status', Booking::STATUS_CHECKED_IN)->update(['status' => Booking::STATUS_CHECKED_OUT]);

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
                $bill->booking?->billingFolio()?->recalculate();
            }

            return $bill;
        });
    }

    /**
     * Lines are sold at the menu price unless the cashier set another price for that line. An
     * overridden line keeps the menu price beside it, so the bill shows what was changed.
     * A manual line (a name and a price, no menu item) is billed as entered and keeps no stock.
     *
     * @param  list<array{id?: ?int, name?: ?string, quantity: int, price?: ?int}>  $cart
     */
    private function addCartLines(Bill $bill, array $cart): void
    {
        $ids = array_filter(array_map(fn ($l) => (int) ($l['id'] ?? 0), $cart));
        $items = PosItem::whereIn('id', $ids)->where('is_active', true)->get()->keyBy('id');

        // The same item (or manual name) at the same price is one line, however many times it was added.
        $lines = [];
        foreach ($cart as $line) {
            if (empty($line['id'])) {
                $name = trim((string) ($line['name'] ?? ''));
                $price = (int) ($line['price'] ?? 0);
                $key = 'm:'.mb_strtolower($name).':'.$price;
                $lines[$key] ??= ['item' => null, 'name' => $name, 'price' => $price, 'quantity' => 0];
                $lines[$key]['quantity'] += (int) $line['quantity'];

                continue;
            }

            $item = $items->get((int) $line['id']);
            if (! $item) {
                throw ValidationException::withMessages(['cart' => 'An item in the order is no longer available. Remove it and try again.']);
            }

            $price = isset($line['price']) ? (int) $line['price'] : $item->price;
            $key = $item->id.':'.$price;
            $lines[$key] ??= ['item' => $item, 'name' => $item->name, 'price' => $price, 'quantity' => 0];
            $lines[$key]['quantity'] += (int) $line['quantity'];
        }

        foreach ($lines as ['item' => $item, 'name' => $name, 'price' => $price, 'quantity' => $quantity]) {
            $billItem = $bill->items()->create([
                'pos_item_id' => $item?->id,
                'kind' => BillItem::KIND_ITEM,
                'description' => $name,
                'unit_price' => $price,
                'list_price' => $item && $price !== $item->price ? $item->price : null,
                'quantity' => $quantity,
                'line_total' => $price * $quantity,
            ]);

            // Items that keep a count are taken off it. A sale is never refused for want of stock.
            if ($item?->track_stock) {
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
     * @param  ?int  $due  What may be paid, when it is not the bill's balance (a deposit before the room charge is on the bill).
     * @param  bool  $advance  Taken before checkout as an advance, and labelled so on the bill.
     */
    private function recordPayments(Bill $bill, User $user, array $payments, bool $exact, ?int $due = null, bool $advance = false): void
    {
        $payments = array_values(array_filter($payments, fn ($p) => (int) ($p['amount'] ?? 0) > 0));
        $sum = array_sum(array_map(fn ($p) => (int) $p['amount'], $payments));
        $due ??= $bill->total - $bill->paid_amount;

        if ($exact && $sum !== $due) {
            throw ValidationException::withMessages(['payments' => 'Payments add up to LKR '.number_format($sum).' but the bill is LKR '.number_format($due).'.']);
        }
        if (! $exact && ($sum === 0 || $sum > $due)) {
            throw ValidationException::withMessages(['payments' => $sum === 0
                ? 'Enter an amount to receive.'
                : 'Payments add up to LKR '.number_format($sum).', more than the balance of LKR '.number_format(max(0, $due)).'.']);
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
                'is_advance' => $advance,
                'user_id' => $user->id,
            ]);
        }
    }

    /**
     * Change a line's description, price and quantity. A room line keeps its quantity of one, and
     * its pre-discount price only while the new price is still below it. A menu item notes its
     * menu price when sold at another, and its stock follows the change in quantity.
     *
     * @param  array{description: string, unit_price: int, quantity?: ?int}  $data
     */
    private function applyLineChange(BillItem $line, array $data, int $billId): void
    {
        $price = (int) $data['unit_price'];
        $room = $line->kind === BillItem::KIND_ROOM;
        $quantity = $room ? 1 : max(1, (int) ($data['quantity'] ?? $line->quantity));
        $item = $line->pos_item_id ? PosItem::find($line->pos_item_id) : null;

        $listPrice = match (true) {
            $room => $line->list_price && $line->list_price > $price ? $line->list_price : null,
            $item !== null => $price !== $item->price ? $item->price : null,
            default => null,
        };

        $change = $quantity - $line->quantity;
        if ($change !== 0 && $item?->track_stock) {
            $item->moveStock(-$change, $change > 0 ? PosStockMovement::TYPE_SALE : PosStockMovement::TYPE_RETURN, ['bill_id' => $billId, 'bill_item_id' => $line->id]);
        }

        $line->update([
            'description' => trim($data['description']),
            'unit_price' => $price,
            'list_price' => $listPrice,
            'quantity' => $quantity,
            'line_total' => $price * $quantity,
        ]);
    }

    /** The restaurant bill a meal line is on, checked to be charged to this open room bill's stay. */
    private function chargedBillOf(Bill $folio, BillItem $line): Bill
    {
        $this->ensureOpenFolio($folio);
        $bill = Bill::whereKey($line->bill_id)->lockForUpdate()->first();

        abort_unless(
            $bill && $bill->type === Bill::TYPE_RESTAURANT && $bill->status === Bill::STATUS_CHARGED
                && in_array((int) $bill->booking_id, array_map('intval', $folio->booking->groupIds()), true),
            404,
        );

        return $bill;
    }

    private function ensureNotBelowPaid(Bill $folio): void
    {
        if ($folio->paid_amount > $folio->total) {
            throw ValidationException::withMessages(['line' => 'That change would make the bill less than what has already been paid. Change or remove a payment first.']);
        }
    }

    /** The lead booking's room bill, opened if it has none yet, at the dollar rate the booking was taken with. */
    private function folioFor(Booking $lead, User $user): Bill
    {
        return $lead->folio()->first() ?? Bill::create([
            'type' => Bill::TYPE_ROOM,
            'status' => Bill::STATUS_OPEN,
            'booking_id' => $lead->id,
            'user_id' => $user->id,
            'service_charge_rate' => Setting::serviceChargeRate(),
            'usd_rate' => $lead->usd_rate > 0 ? $lead->usd_rate : null,
        ]);
    }

    /** @param list<array{amount?: mixed}> $payments */
    private function hasAmount(array $payments): bool
    {
        return collect($payments)->sum(fn ($p) => (int) ($p['amount'] ?? 0)) > 0;
    }

    private function ensureOpenFolio(Bill $folio): void
    {
        if ($folio->type !== Bill::TYPE_ROOM || $folio->status !== Bill::STATUS_OPEN) {
            throw ValidationException::withMessages(['folio' => 'This room bill is closed.']);
        }
    }
}
