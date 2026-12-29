@extends('pos.print.layout')

@section('title', 'Bill '.$bill->number)

@section('slip')
    <div class="row"><span>Bill {{ $bill->number }}</span><span>{{ $bill->created_at->timezone($tz)->format('d M Y H:i') }}</span></div>
    @if ($bill->user)<div>Cashier: {{ $bill->user->name }}</div>@endif
    @if ($bill->customer)<div>Customer: {{ $bill->customer->name }}</div>@endif
    @if ($bill->booking)
        <div>Room: {{ $bill->booking->cottage?->name }} · {{ $bill->booking->name }} ({{ $bill->booking->reference }})</div>
    @endif
    @if ($bill->notes)<div>Note: {{ $bill->notes }}</div>@endif
    <hr class="rule">

    <table>
        <thead>
            <tr><th>Item</th><th class="num">Qty</th><th class="num">Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($bill->items as $line)
                <tr>
                    <td class="item">
                        {{ $line->description }}
                        <div class="sub">@ {{ $lkr($line->unit_price) }}</div>
                    </td>
                    <td class="num">{{ $line->quantity }}</td>
                    <td class="num">{{ $lkr($line->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <hr class="rule">

    <div class="row"><span>Subtotal</span><span>{{ $lkr($bill->subtotal) }}</span></div>
    @if ($bill->service_charge_amount > 0)
        <div class="row"><span>Service charge ({{ $bill->service_charge_rate }}%)</span><span>{{ $lkr($bill->service_charge_amount) }}</span></div>
    @endif
    @if ($bill->discount_amount > 0)
        <div class="row">
            <span>Discount{{ $bill->discount_type === 'percent' ? ' ('.$bill->discount_value.'%)' : '' }}</span>
            <span>-{{ $lkr($bill->discount_amount) }}</span>
        </div>
    @endif
    <hr class="rule solid">
    <div class="row total"><span>TOTAL LKR</span><span>{{ $lkr($bill->total) }}</span></div>
    @if ($bill->usd_rate > 0)
        <div class="row small"><span>USD @ {{ rtrim(rtrim(number_format($bill->usd_rate, 2), '0'), '.') }}</span><span>USD {{ $usd($bill->toUsd($bill->total)) }}</span></div>
    @endif

    @if ($bill->payments->isNotEmpty())
        <hr class="rule">
        @foreach ($bill->payments as $payment)
            <div class="row"><span>{{ $methods[$payment->method] ?? $payment->method }}</span><span>{{ $lkr($payment->amount) }}</span></div>
            @if ($payment->tendered)
                <div class="row indent"><span>Received</span><span>{{ $lkr($payment->tendered) }}</span></div>
            @endif
            @if ($payment->change > 0)
                <div class="row indent"><span>Change</span><span>{{ $lkr($payment->change) }}</span></div>
            @endif
            @if ($payment->reference)
                <div class="indent small">Ref: {{ $payment->reference }}</div>
            @endif
        @endforeach
    @endif

    @if (in_array($bill->status, [\App\Models\Bill::STATUS_CHARGED, \App\Models\Bill::STATUS_SETTLED], true))
        <div class="flag">CHARGED TO ROOM</div>
        <div class="center small">Payable with the room bill at checkout</div>
    @endif
    @if ($bill->status === \App\Models\Bill::STATUS_VOID)
        <div class="flag">*** VOID ***</div>
    @endif

    <hr class="rule">
    <div class="footer">Thank you! Come again.</div>
@endsection
