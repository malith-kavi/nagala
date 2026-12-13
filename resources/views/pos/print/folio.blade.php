@extends('pos.print.layout')

@section('title', 'Room bill '.$folio->number)

@section('slip')
    <div class="center title">{{ $folio->status === \App\Models\Bill::STATUS_PAID ? 'INVOICE' : 'ROOM BILL' }}</div>
    <div class="row"><span>{{ $folio->number }}</span><span>{{ now($tz)->format('d M Y H:i') }}</span></div>
    <hr class="rule">

    <div>Guest: {{ $booking->name }}</div>
    @if ($booking->phone)<div>Tel: {{ $booking->phone }}</div>@endif
    <div>{{ $booking->cottage?->name }}{{ $booking->package ? ' · '.$booking->package->name : '' }}</div>
    <div>
        {{ $booking->check_in->format('d M') }} – {{ $booking->check_out->format('d M Y') }}
        · {{ $booking->nights }} {{ $booking->nights === 1 ? 'night' : 'nights' }}
        · {{ $booking->guests }} {{ $booking->guests === 1 ? 'guest' : 'guests' }}
    </div>
    @if ($booking->external_reference)<div>Booking.com {{ $booking->external_reference }}</div>@endif
    <hr class="rule">

    <table>
        <thead>
            <tr><th>Description</th><th class="num">Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($folio->items->where('kind', \App\Models\BillItem::KIND_ROOM) as $line)
                <tr><td class="item">{{ $line->description }}</td><td class="num">{{ $lkr($line->line_total) }}</td></tr>
            @endforeach

            @foreach ($chargedBills as $charged)
                <tr>
                    <td class="item">
                        Restaurant {{ $charged->number }} · {{ $charged->created_at->timezone($tz)->format('d M') }}
                        @foreach ($charged->items as $item)
                            <div class="sub indent">{{ $item->quantity }} x {{ $item->description }}</div>
                        @endforeach
                        @if ($charged->discount_amount > 0)
                            <div class="sub indent">Discount -{{ $lkr($charged->discount_amount) }}</div>
                        @endif
                        @if ($charged->service_charge_amount > 0)
                            <div class="sub indent">Service charge {{ $lkr($charged->service_charge_amount) }}</div>
                        @endif
                    </td>
                    <td class="num">{{ $lkr($charged->total) }}</td>
                </tr>
            @endforeach

            @foreach ($folio->items->where('kind', '!=', \App\Models\BillItem::KIND_ROOM) as $line)
                <tr>
                    <td class="item">
                        {{ $line->description }}
                        <div class="sub">{{ $line->quantity }} x {{ $lkr($line->unit_price) }}</div>
                    </td>
                    <td class="num">{{ $lkr($line->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <hr class="rule">

    <div class="row"><span>Subtotal</span><span>{{ $lkr($folio->subtotal) }}</span></div>
    @if ($folio->discount_amount > 0)
        <div class="row">
            <span>Discount{{ $folio->discount_type === 'percent' ? ' ('.$folio->discount_value.'%)' : '' }}</span>
            <span>-{{ $lkr($folio->discount_amount) }}</span>
        </div>
    @endif
    @if ($folio->service_charge_amount > 0)
        <div class="row"><span>Service charge ({{ $folio->service_charge_rate }}%)</span><span>{{ $lkr($folio->service_charge_amount) }}</span></div>
    @endif
    <hr class="rule solid">
    <div class="row total"><span>TOTAL LKR</span><span>{{ $lkr($folio->total) }}</span></div>

    @if ($folio->payments->isNotEmpty())
        <hr class="rule">
        @foreach ($folio->payments as $payment)
            <div class="row">
                <span>{{ $methods[$payment->method] ?? $payment->method }} · {{ $payment->created_at->timezone($tz)->format('d M') }}</span>
                <span>-{{ $lkr($payment->amount) }}</span>
            </div>
            @if ($payment->change > 0)
                <div class="row indent"><span>Received {{ $lkr($payment->tendered) }}, change</span><span>{{ $lkr($payment->change) }}</span></div>
            @endif
            @if ($payment->reference)
                <div class="indent small">Ref: {{ $payment->reference }}</div>
            @endif
        @endforeach
    @endif

    <hr class="rule solid">
    @if ($folio->balance > 0)
        <div class="row total"><span>BALANCE DUE</span><span>{{ $lkr($folio->balance) }}</span></div>
    @else
        <div class="flag">PAID IN FULL</div>
    @endif

    @if ($settings['bill_bank_details'] ?? '')
        <div class="bank small"><strong>Bank details</strong>
{{ $settings['bill_bank_details'] }}</div>
    @endif

    <hr class="rule">
    <div class="footer">Thank you for staying with us.</div>
@endsection
