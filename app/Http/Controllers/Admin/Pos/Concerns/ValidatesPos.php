<?php

namespace App\Http\Controllers\Admin\Pos\Concerns;

use App\Models\Payment;
use Illuminate\Validation\Rule;

trait ValidatesPos
{
    /**
     * Rules for a list of items and quantities, under the "cart" key. A line may carry a price
     * the cashier set for this order only; without one it sells at the menu price.
     */
    protected function cartRules(): array
    {
        return [
            'cart' => ['required', 'array', 'min:1', 'max:100'],
            'cart.*.id' => ['required', 'integer', 'exists:pos_items,id'],
            'cart.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'cart.*.price' => ['nullable', 'integer', 'min:0', 'max:10000000'],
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

    protected function discountRules(): array
    {
        return [
            'discount_type' => ['nullable', Rule::in(['amount', 'percent'])],
            'discount_value' => ['nullable', 'integer', 'min:0', 'max:100000000', Rule::when(request('discount_type') === 'percent', 'max:100')],
        ];
    }
}
