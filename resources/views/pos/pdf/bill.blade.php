@extends('pos.pdf.layout')

@section('title', 'Bill '.$bill->number)

@section('heading')
    <div class="doc-title">Bill</div>
    <div class="mono">{{ $bill->number }}</div>
    <div class="muted">{{ $bill->created_at->timezone($tz)->format('j M Y, H:i') }}</div>
    @switch($bill->status)
        @case(\App\Models\Bill::STATUS_VOID)<div class="void">VOID</div>@break
        @case(\App\Models\Bill::STATUS_PAID)<div class="paid">PAID</div>@break
        @default<div class="open">CHARGED TO ROOM</div>
    @endswitch
@endsection

@section('body')
    <table class="parties">
        <tr>
            <td>
                @if ($bill->booking)
                    <div class="label">Charged to room</div>
                    <strong>{{ $bill->booking->name }}</strong><br>
                    <span class="muted">{{ $bill->booking->cottage?->name }} · {{ $bill->booking->reference }}</span>
                @else
                    <div class="label">Customer</div>
                    <strong>{{ $bill->customer?->name ?? 'Walk-in' }}</strong>
                    @if ($bill->customer?->phone)<br><span class="muted">{{ $bill->customer->phone }}</span>@endif
                @endif
            </td>
            <td>
                @if ($bill->user)<div class="label">Cashier</div>{{ $bill->user->name }}@endif
                @if ($bill->notes)<div class="small muted">Note: {{ $bill->notes }}</div>@endif
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr><th>Item</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount (LKR)</th></tr>
        </thead>
        <tbody>
            @foreach ($bill->items as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td class="num">{{ $line->quantity }}</td>
                    <td class="num">{{ $lkr($line->unit_price) }}</td>
                    <td class="num">{{ $lkr($line->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td class="right">LKR {{ $lkr($bill->subtotal) }}</td></tr>
        @if ($bill->service_charge_amount > 0)
            <tr><td>Service charge ({{ $bill->service_charge_rate }}%)</td><td class="right">LKR {{ $lkr($bill->service_charge_amount) }}</td></tr>
        @endif
        @if ($bill->discount_amount > 0)
            <tr><td>Discount{{ $bill->discount_type === 'percent' ? ' ('.$bill->discount_value.'%)' : '' }}</td><td class="right">− LKR {{ $lkr($bill->discount_amount) }}</td></tr>
        @endif
        <tr class="strong"><td>Total</td><td class="right">LKR {{ $lkr($bill->total) }}</td></tr>
        @include('pos.pdf.usd', ['amount' => $bill->total])
        @foreach ($bill->payments as $payment)
            <tr>
                <td>Paid · {{ $methods[$payment->method] ?? $payment->method }}</td>
                <td class="right">LKR {{ $lkr($payment->amount) }}</td>
            </tr>
            @if ($payment->change > 0)
                <tr class="usd"><td>Received {{ $lkr($payment->tendered) }}, change</td><td class="right">LKR {{ $lkr($payment->change) }}</td></tr>
            @endif
            @if ($payment->reference)
                <tr class="usd"><td colspan="2">Ref: {{ $payment->reference }}</td></tr>
            @endif
        @endforeach
    </table>
@endsection

@section('thanks', 'Thank you! Come again.')
