@extends('pos.pdf.layout')

@section('title', 'Invoice '.$folio->number)

@section('heading')
    <div class="doc-title">Invoice</div>
    <div class="mono">{{ $folio->number }}</div>
    <div class="muted">{{ now($tz)->format('j M Y') }}</div>
    <div class="{{ $folio->status === \App\Models\Bill::STATUS_PAID ? 'paid' : 'open' }}">{{ $folio->status === \App\Models\Bill::STATUS_PAID ? 'PAID' : 'OPEN' }}</div>
@endsection

@section('body')
    @php($guests = $stays->sum('guests'))
    <table class="parties">
        <tr>
            <td>
                <div class="label">Guest</div>
                <strong>{{ $booking->name }}</strong><br>
                @if ($booking->phone)<span class="muted">{{ $booking->phone }}</span><br>@endif
                @if ($booking->email)<span class="muted">{{ $booking->email }}</span>@endif
            </td>
            <td>
                <div class="label">Stay</div>
                <strong>{{ $stays->pluck('cottage')->filter()->join(', ') }}{{ $booking->package ? ' · '.$booking->package->name : '' }}</strong><br>
                <span class="muted">
                    {{ $booking->check_in->format('j M Y') }} – {{ $booking->check_out->format('j M Y') }}
                    · {{ $booking->nights }} {{ $booking->nights === 1 ? 'night' : 'nights' }}
                    · {{ $guests }} {{ $guests === 1 ? 'guest' : 'guests' }}
                </span>
                @if ($booking->external_reference)<br><span class="muted">Booking.com ref {{ $booking->external_reference }}</span>@endif
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr><th>Description</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount (LKR)</th></tr>
        </thead>
        <tbody>
            @foreach ($folio->items->where('kind', \App\Models\BillItem::KIND_ROOM) as $line)
                <tr>
                    <td>
                        {{ $line->description }}
                        @if ($line->list_price && $line->list_price > $line->unit_price)
                            <div class="small muted">{{ $lkr($line->list_price) }} less discount {{ $lkr($line->list_price - $line->unit_price) }}</div>
                        @endif
                    </td>
                    <td class="num">{{ $line->quantity }}</td>
                    <td class="num">{{ $lkr($line->unit_price) }}</td>
                    <td class="num">{{ $lkr($line->line_total) }}</td>
                </tr>
            @endforeach
            @foreach ($chargedBills as $charged)
                @foreach ($charged->items as $item)
                    <tr>
                        <td>{{ $item->description }} <span class="small muted">· {{ $charged->created_at->timezone($tz)->format('j M') }}</span></td>
                        <td class="num">{{ $item->quantity }}</td>
                        <td class="num">{{ $lkr($item->unit_price) }}</td>
                        <td class="num">{{ $lkr($item->line_total) }}</td>
                    </tr>
                @endforeach
            @endforeach
            @foreach ($folio->items->where('kind', '!=', \App\Models\BillItem::KIND_ROOM) as $line)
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
        <tr><td>Subtotal</td><td class="right">LKR {{ $lkr($summary['subtotal']) }}</td></tr>
        @if ($summary['service_charge_amount'] > 0)
            <tr><td>Service charge ({{ $summary['service_charge_rate'] }}%, food)</td><td class="right">LKR {{ $lkr($summary['service_charge_amount']) }}</td></tr>
        @endif
        @if ($summary['discount_amount'] > 0)
            <tr><td>Discount</td><td class="right">− LKR {{ $lkr($summary['discount_amount']) }}</td></tr>
        @endif
        <tr class="strong"><td>Total</td><td class="right">LKR {{ $lkr($summary['total']) }}</td></tr>
        @include('pos.pdf.usd', ['bill' => $folio, 'amount' => $summary['total']])
        @foreach ($folio->payments as $payment)
            <tr>
                <td>{{ $payment->is_advance ? 'Advance' : 'Paid' }} · {{ $methods[$payment->method] ?? $payment->method }} · {{ $payment->created_at->timezone($tz)->format('j M') }}</td>
                <td class="right">− LKR {{ $lkr($payment->amount) }}</td>
            </tr>
        @endforeach
        <tr class="strong"><td>Balance due</td><td class="right">LKR {{ $lkr($summary['balance']) }}</td></tr>
        @if ($summary['balance'] > 0)
            @include('pos.pdf.usd', ['bill' => $folio, 'amount' => $summary['balance']])
        @endif
    </table>
@endsection

@section('thanks', 'Thank you for staying with us.')
