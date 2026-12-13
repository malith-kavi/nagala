{{--
    An 80 mm thermal slip. The till loads this page in a hidden frame and calls print() on it
    (resources/js/Components/Pos/thermalPrint.js); the receipt page also shows it as a preview.

    80 mm rolls print about 72 mm wide, so the slip is 72 mm and centred: it fits drivers set to
    either 80 mm or 72 mm paper. No @page size: the roll length comes from the printer driver,
    and a zero margin leaves the browser no room for its own header and footer.
--}}
{{-- $settings, $tz and $lkr come from the view composer in AppServiceProvider. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>@yield('title')</title>
    <style>
        @page { margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #fff; }
        body {
            color: #000;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.3;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .slip { width: 72mm; max-width: 100%; margin: 0 auto; padding: 3mm 2mm 6mm; }
        .center { text-align: center; }
        .right { text-align: right; }
        .shop { font-size: 16px; font-weight: 800; text-transform: uppercase; letter-spacing: .02em; }
        .title { font-size: 14px; font-weight: 800; margin-top: 2px; }
        .small { font-size: 11px; }
        .rule { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
        .rule.solid { border-top-style: solid; }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .row > :last-child { white-space: nowrap; text-align: right; }
        .total { font-size: 15px; font-weight: 800; }
        .flag { margin-top: 6px; font-size: 15px; font-weight: 800; text-align: center; }
        table { width: 100%; border-collapse: collapse; }
        th { font-size: 11px; text-align: left; border-bottom: 1px solid #000; padding-bottom: 2px; }
        td { vertical-align: top; padding: 2px 0; }
        td.num, th.num { text-align: right; white-space: nowrap; padding-left: 4px; }
        .item { word-break: break-word; }
        .sub { font-size: 11px; font-weight: 500; }
        .indent { padding-left: 8px; }
        .footer { margin-top: 6px; text-align: center; }
        /* Thermal paper prints in black only: grey the logo so the printer dithers it evenly. */
        .logo { display: block; width: 56mm; max-width: 100%; height: auto; margin: 0 auto 3px; filter: grayscale(1) contrast(1.15); }
        .phones { display: inline-flex; align-items: center; gap: 3px; }
        .phones svg { width: 11px; height: 11px; flex: none; }
        .bank { margin-top: 6px; border: 1px solid #000; padding: 4px 6px; white-space: pre-line; }
    </style>
</head>
<body>
    <div class="slip">
        <div class="center">
            <img class="logo" src="{{ asset('images/logo/nagala-logo.webp') }}" width="710" height="240" alt="{{ $settings['site_name'] }}">
            @if ($settings['address'])<div class="small">{{ $settings['address'] }}</div>@endif
            @php($phones = ($settings['bill_phones'] ?? '') ?: $settings['phone'])
            @if ($phones)
                <div class="small phones">
                    {{-- Phone and WhatsApp --}}
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-label="Phone"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-label="WhatsApp"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.28-.1-.48-.15-.68.15-.2.3-.77.97-.95 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35ZM12.04 21.8h-.01a9.86 9.86 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1 15.29-12.2 9.8 9.8 0 0 1 2.89 6.98c0 5.45-4.44 9.85-9.8 9.85Zm8.4-18.25A11.82 11.82 0 0 0 12.04 0C5.5 0 .16 5.33.16 11.88c0 2.1.55 4.14 1.59 5.94L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.88-5.33 11.89-11.89a11.82 11.82 0 0 0-3.5-8.36Z"/></svg>
                    <span>{{ $phones }}</span>
                </div>
            @endif
        </div>
        <hr class="rule">
        @yield('slip')
    </div>
</body>
</html>
