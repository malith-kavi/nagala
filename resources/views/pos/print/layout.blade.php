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
    </style>
</head>
<body>
    <div class="slip">
        <div class="center">
            <div class="shop">{{ $settings['site_name'] }}</div>
            @if ($settings['address'])<div class="small">{{ $settings['address'] }}</div>@endif
            @if ($settings['phone'])<div class="small">Tel: {{ $settings['phone'] }}</div>@endif
        </div>
        <hr class="rule">
        @yield('slip')
    </div>
</body>
</html>
