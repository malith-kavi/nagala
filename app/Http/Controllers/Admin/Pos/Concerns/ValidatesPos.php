<?php

namespace App\Http\Controllers\Admin\Pos\Concerns;

use App\Models\Payment;
use Illuminate\Validation\Rule;

trait ValidatesPos
{
    /**
     * Rules for a list of items and quantities, under the "cart" key. A line may carry a price
     * the cashier set for this order only; without one it sells at the menu price. A manual line
     * has a name and a price instead of a menu item.
     */
    protected function cartRules(): array
    {
        return [
            'cart' => ['required', 'array', 'min:1', 'max:100'],
            'cart.*.id' => ['nullable', 'required_without:cart.*.name', 'integer', 'exists:pos_items,id'],
            'cart.*.name' => ['nullable', 'required_without:cart.*.id', 'string', 'max:120'],
            'cart.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'cart.*.price' => ['nullable', 'required_without:cart.*.id', 'integer', 'min:0', 'max:10000000'],
        ];
    }

    /** Rules for split payments, under the "payments" key. */
    protected function paymentRules(bool $required = true): array
    {
        return [
            'payments' => [$required ? 'required' : 'nullable', 'array', 'max:5'],
            'payments.*.method' => ['required', Rule::in(array_keys(Payment::METHODS))],
            'payments.*.amount' => ['required', 'integer', 'min:0', 'max:100000000'],
            'payments.*.tendered' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** Rules for correcting a line on a bill: its description, price and quantity. */
    protected function lineRules(): array
    {
        return [
            'description' => ['required', 'string', 'max:190'],
            'unit_price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ];
    }

    /** Rules for correcting a payment already taken. */
    protected function paymentEditRules(): array
    {
        return [
            'method' => ['required', Rule::in(array_keys(Payment::METHODS))],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** The LKR to USD rate on a bill: LKR for one dollar, up to two decimals. */
    protected function usdRateRules(): array
    {
        return ['usd_rate' => ['nullable', 'numeric', 'min:0', 'max:100000', 'decimal:0,2']];
    }

    protected function discountRules(): array
    {
        return [
            'discount_type' => ['nullable', Rule::in(['amount', 'percent'])],
            'discount_value' => ['nullable', 'integer', 'min:0', 'max:100000000', Rule::when(request('discount_type') === 'percent', 'max:100')],
        ];
    }
}
