@extends('pos.print.layout')

@section('title', 'Room bill '.$folio->number)

@section('slip')
    <div class="center title">{{ $folio->status === \App\Models\Bill::STATUS_PAID ? 'INVOICE' : 'ROOM BILL' }}</div>
    <div class="row"><span>{{ $folio->number }}</span><span>{{ now($tz)->format('d M Y H:i') }}</span></div>
    <hr class="rule">

    <div>Guest: {{ $booking->name }}</div>
    @if ($booking->phone)<div>Tel: {{ $booking->phone }}</div>@endif
    @php($guests = $stays->sum('guests'))
    <div>{{ $stays->pluck('cottage')->filter()->join(', ') }}{{ $booking->package ? ' · '.$booking->package->name : '' }}</div>
    <div>
        {{ $booking->check_in->format('d M') }} – {{ $booking->check_out->format('d M Y') }}
        · {{ $booking->nights }} {{ $booking->nights === 1 ? 'night' : 'nights' }}
        · {{ $guests }} {{ $guests === 1 ? 'guest' : 'guests' }}
    </div>
    @if ($booking->external_reference)<div>Booking.com {{ $booking->external_reference }}</div>@endif
    <hr class="rule">

    <table>
        <thead>
            <tr><th>Description</th><th class="num">Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($folio->items->where('kind', \App\Models\BillItem::KIND_ROOM) as $line)
                <tr>
                    <td class="item">
                        {{ $line->description }}
                        @if ($line->list_price && $line->list_price > $line->unit_price)
                            <div class="sub indent">{{ $lkr($line->list_price) }} less discount {{ $lkr($line->list_price - $line->unit_price) }}</div>
                        @endif
                    </td>
                    <td class="num">{{ $lkr($line->line_total) }}</td>
                </tr>
            @endforeach

            {{-- Meals charged to the room, item by item; their discounts and service charge are in the totals. --}}
            @foreach ($chargedBills as $charged)
                @foreach ($charged->items as $item)
                    <tr>
                        <td class="item">
                            {{ $item->description }}
                            <div class="sub">{{ $item->quantity }} x {{ $lkr($item->unit_price) }} · {{ $charged->created_at->timezone($tz)->format('d M') }}</div>
                        </td>
                        <td class="num">{{ $lkr($item->line_total) }}</td>
                    </tr>
                @endforeach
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

    <div class="row"><span>Subtotal</span><span>{{ $lkr($summary['subtotal']) }}</span></div>
    @if ($summary['service_charge_amount'] > 0)
        <div class="row"><span>Service charge ({{ $summary['service_charge_rate'] }}%, food)</span><span>{{ $lkr($summary['service_charge_amount']) }}</span></div>
    @endif
    @if ($summary['discount_amount'] > 0)
        <div class="row"><span>Discount</span><span>-{{ $lkr($summary['discount_amount']) }}</span></div>
    @endif
    <hr class="rule solid">
    <div class="row total"><span>TOTAL LKR</span><span>{{ $lkr($folio->total) }}</span></div>
    @if ($folio->usd_rate > 0)
        <div class="row small"><span>USD @ {{ rtrim(rtrim(number_format($folio->usd_rate, 2), '0'), '.') }}</span><span>USD {{ $usd($folio->toUsd($folio->total)) }}</span></div>
    @endif

    @if ($folio->payments->isNotEmpty())
        <hr class="rule">
        @foreach ($folio->payments as $payment)
            <div class="row">
                <span>{{ $payment->is_advance ? 'Advance' : 'Paid' }} · {{ $methods[$payment->method] ?? $payment->method }} · {{ $payment->created_at->timezone($tz)->format('d M') }}</span>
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
