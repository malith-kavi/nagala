{{-- The dollar figure under an LKR total, at the rate entered on the bill. --}}
@if ($bill->usd_rate > 0)
    <tr class="usd"><td>USD at {{ rtrim(rtrim(number_format($bill->usd_rate, 2), '0'), '.') }}</td><td class="right">USD {{ $usd($bill->toUsd($amount)) }}</td></tr>
@endif
