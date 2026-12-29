{{--
    An A4 bill for download as a PDF (dompdf). dompdf has no flexbox or grid: the layout is
    tables. DejaVu Sans is built in and has the dashes and symbols used here.
    $settings, $tz, $lkr and $usd come from the view composer in AppServiceProvider.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 14mm 14mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1c1917; line-height: 1.35; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .muted { color: #57534e; }
        .small { font-size: 8.5pt; }
        .right { text-align: right; }
        .head td { padding-bottom: 12px; border-bottom: 1px solid #d6d3d1; }
        .logo { height: 60px; }
        .doc-title { font-size: 20pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        .paid { color: #15803d; font-weight: bold; }
        .open { color: #b45309; font-weight: bold; }
        .void { color: #b91c1c; font-weight: bold; }
        .parties td { padding: 14px 0; width: 50%; }
        .label { font-size: 7.5pt; font-weight: bold; text-transform: uppercase; color: #78716c; }
        .lines th { font-size: 7.5pt; text-transform: uppercase; color: #78716c; text-align: left; padding: 6px 4px; border-top: 1px solid #d6d3d1; border-bottom: 1px solid #d6d3d1; }
        .lines td { padding: 6px 4px; border-bottom: 1px solid #f5f5f4; }
        .lines .num { text-align: right; white-space: nowrap; }
        .totals { width: 300px; margin-left: auto; margin-top: 10px; }
        .totals td { padding: 2px 0; }
        .totals td.right { white-space: nowrap; padding-left: 12px; }
        .totals .strong td { border-top: 1px solid #d6d3d1; padding-top: 4px; font-size: 11.5pt; font-weight: bold; }
        .totals .usd td { padding-top: 0; font-size: 9pt; color: #57534e; }
        .bank { margin-top: 26px; width: 300px; border: 1px solid #d6d3d1; padding: 8px 10px; }
        .footer { margin-top: 30px; text-align: center; color: #78716c; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <img class="logo" src="{{ public_path('images/logo/nagala-logo-print.png') }}" alt="{{ $settings['site_name'] }}"><br>
                @if ($settings['address'])<span class="muted">{{ $settings['address'] }}</span><br>@endif
                @php($phones = ($settings['bill_phones'] ?? '') ?: $settings['phone'])
                @if ($phones)<span class="muted">Tel / WhatsApp: {{ $phones }}</span><br>@endif
                @if ($settings['email'])<span class="muted">{{ $settings['email'] }}</span>@endif
            </td>
            <td class="right">
                @yield('heading')
            </td>
        </tr>
    </table>

    @yield('body')

    @if ($settings['bill_bank_details'] ?? '')
        <div class="bank">
            <div class="label">Bank details</div>
            <div>{!! nl2br(e($settings['bill_bank_details'])) !!}</div>
        </div>
    @endif

    <p class="footer">@yield('thanks')</p>
</body>
</html>
