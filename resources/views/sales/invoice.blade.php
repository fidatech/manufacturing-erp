{{--
    The printed sales bill, laid out like the client's own Excel bill (invoice_sample.xlsx):
    seven columns, the logo across the top, contact details with a QR code, the lines, totals and signature,
    and the note at the foot of the page. One A4 page; a long bill runs on to more pages, the item heading repeated.
    Black and white only, so it prints and photocopies cleanly.
--}}
@php
    use App\Support\Num;

    $code = $sale->currency->code;
    $symbol = ['USD' => '$', 'AFN' => '؋', 'PKR' => 'Rs', 'EUR' => '€', 'IRR' => '﷼'][$code] ?? $code;
    $unit = fn ($line) => $line->item->unit->name ?: $line->item->unit->symbol;
    // what the customer owes after this bill = this bill - received + what was owed before
    $grand = Num::add(Num::sub($sale->total, $sale->received), $sale->previous_balance);
    $rows = $sale->lines->count();
    $emails = array_filter([setting('company_email'), setting('company_email_2')]);
@endphp
<!DOCTYPE html>
<html lang="fa" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $title }}</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:16px;background:#e5e7eb;color:#000;font:700 14px/1.3 system-ui,-apple-system,'Segoe UI',Tahoma,Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bar{max-width:794px;margin:0 auto 12px;display:flex;gap:8px}
.bar button,.bar a{font:inherit;padding:8px 14px;border:1px solid #000;background:#fff;color:#000;text-decoration:none;cursor:pointer}
.sheet{position:relative;max-width:794px;margin:0 auto;background:#fff;padding:22px;display:flex;flex-direction:column;aspect-ratio:194/279}
.bill.items{margin-top:8px}
.bill tr{break-inside:avoid;page-break-inside:avoid}
.bill tbody.sums{break-inside:avoid;page-break-inside:avoid}
.bill thead{display:table-header-group}
.foot-note{margin-top:auto;padding:8px 16px 0;border-top:1.5px solid #000;text-align:center;direction:rtl;font-size:11.5px;line-height:1.6;overflow-wrap:anywhere}
table.bill{width:100%;border-collapse:collapse;table-layout:fixed;border:2.5px solid #000}
.bill td{border:1px solid #000;padding:2px 6px;vertical-align:middle;overflow:hidden}
.bill .rtl{direction:rtl;text-align:right}
.bill .c{text-align:center}
.bill .thick-b{border-bottom:2.5px solid #000}
.bill .thick-t,.bill tr.thick-t>td{border-top:2.5px solid #000}
.logo{height:118px;text-align:center}
.logo img{max-width:92%;max-height:96px;display:inline-block}
.logo h1{margin:0;font-size:30px}
.contact{height:84px;padding:4px 6px!important}
.contact-in{display:flex;align-items:center;gap:8px;direction:ltr}
.contact-in img{width:66px;height:66px;flex-shrink:0;image-rendering:pixelated}
.contact-lines{font-size:10px;line-height:1.3;font-weight:600;min-width:0}
.contact-lines div{display:flex;align-items:flex-start;gap:5px}
.contact-lines svg{width:10px;height:10px;margin-top:2px;flex-shrink:0;fill:#000}
.contact-lines .fa{direction:rtl;font-size:10px}
.big{font-size:19px}
.val{font-weight:400;font-size:16px;font-family:'Times New Roman',Times,serif}
.who{height:48px;font-size:14px}
.who .val{font-weight:700;font-size:14px;font-family:inherit;padding-right:10px}
.gap td{height:8px;border-left:0;border-right:0;padding:0}
.head td{height:34px;text-align:center;font-size:14px}
.line td{height:31px;font-size:13.5px;padding:2px 8px}
.money{display:flex;justify-content:space-between;gap:4px;direction:ltr}
.split{display:flex;justify-content:space-between;align-items:center;gap:8px}
.split .en{direction:ltr;text-decoration:underline;font-size:12.5px}
.sum td{height:31px;padding:2px 10px}
.sum .label{text-align:center;direction:rtl;white-space:nowrap;padding:2px 6px;font-size:13px}
.sign{text-align:right;direction:rtl;vertical-align:middle!important;font-size:16px;padding-right:12px!important}
.note{text-align:center;direction:rtl;font-size:11.5px;line-height:1.6;padding:6px 16px!important;min-height:28px;white-space:normal;overflow-wrap:anywhere;overflow:visible!important}
.void{position:absolute;top:42%;left:50%;transform:translate(-50%,-50%) rotate(-18deg);border:5px solid #000;padding:8px 26px;font-size:46px;font-weight:900;opacity:.35;letter-spacing:4px;pointer-events:none}

@media print{body{background:#fff;padding:0}.bar{display:none}.sheet{max-width:none;padding:0}.foot-note{break-inside:avoid}}
</style>
{{ \App\Support\Fonts::style() }}
@include('partials.pdf')
@include('partials.print-margins', ['margin' => 8])
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">{{ __('Print') }}</button>
    <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">PDF</a>
    <a href="{{ route('sales.show', ['id' => $sale->id]) }}">{{ __('Back') }}</a>
    <a href="{{ route('sales.print', ['id' => $sale->id, 'paper' => 'delivery']) }}">{{ __('Delivery note') }}</a>
</div>
<div class="sheet" data-paper>
    @if ($sale->status === 'cancelled')
        <div class="void" dir="rtl">باطل · CANCELLED</div>
    @endif
    <table class="bill">
        {{-- the seven columns of the Excel bill, left to right: A total, B price, C qty, D unit, E-F details, G number --}}
        <colgroup>
            <col style="width:15.4%"><col style="width:12.5%"><col style="width:8.1%"><col style="width:8.1%">
            <col style="width:25.1%"><col style="width:23.6%"><col style="width:7.2%">
        </colgroup>

        <tr>
            <td colspan="7" class="logo thick-b">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ setting('company_name') }}">
                @else
                    <h1>{{ setting('company_name', config('app.name')) }}</h1>
                @endif
            </td>
        </tr>

        <tr>
            <td colspan="4" rowspan="2" class="contact">
                <div class="contact-in">
                    @if ($qr)
                        <img src="{{ $qr }}" alt="">
                    @endif
                    <div class="contact-lines">
                        @if (setting('company_phone'))
                            <div><svg viewBox="0 0 512 512"><path d="M164.9 24.6c-7.7-18.6-28-28.5-47.4-23.2l-88 24C12.1 30.2 0 46 0 64C0 311.4 200.6 512 448 512c18 0 33.8-12.1 38.6-29.5l24-88c5.3-19.4-4.6-39.7-23.2-47.4l-96-40c-16.3-6.8-35.2-2.1-46.3 11.6L304.7 368C234.3 334.7 177.3 277.7 144 207.3L193.3 167c13.7-11.2 18.4-30 11.6-46.3l-40-96z"/></svg><span dir="ltr">{{ setting('company_phone') }}</span></div>
                        @endif
                        @foreach ($emails as $email)
                            <div><svg viewBox="0 0 512 512"><path d="M48 64C21.5 64 0 85.5 0 112c0 15.1 7.1 29.3 19.2 38.4L236.8 313.6c11.4 8.5 27 8.5 38.4 0L492.8 150.4c12.1-9.1 19.2-23.3 19.2-38.4c0-26.5-21.5-48-48-48H48zM0 176V384c0 35.3 28.7 64 64 64H448c35.3 0 64-28.7 64-64V176L294.4 339.2c-22.8 17.1-54 17.1-76.8 0L0 176z"/></svg><span dir="ltr">{{ $email }}</span></div>
                        @endforeach
                        @foreach (array_filter([setting('company_address'), setting('company_address_local')]) as $address)
                            <div @class(['fa' => $loop->index === 1])><svg viewBox="0 0 384 512"><path d="M215.7 499.2C267 435 384 279.4 384 192C384 86 298 0 192 0S0 86 0 192c0 87.4 117 243 168.3 307.2c12.3 15.3 35.1 15.3 47.4 0zM192 128a64 64 0 1 1 0 128 64 64 0 1 1 0-128z"/></svg><span dir="auto">{{ $address }}</span></div>
                        @endforeach
                    </div>
                </div>
            </td>
            <td class="c val" style="height:42px;border-right:0" dir="ltr">{{ fmt_date($sale->date) }}</td>
            <td colspan="2" class="rtl big" style="border-left:0">تاریخ:</td>
        </tr>
        <tr>
            <td class="c val" style="height:42px;border-right:0" dir="ltr">{{ $sale->bill_no ?: $sale->number }}</td>
            <td colspan="2" class="rtl big" style="border-left:0">بل نمبر:</td>
        </tr>

        <tr class="who">
            <td colspan="4" class="rtl">شماره تماس گیرنده: <span class="val" dir="ltr">{{ $sale->customer->phone }}</span></td>
            <td colspan="3" class="rtl">اسم مشتری: <span class="val">{{ $sale->customer->name }}</span></td>
        </tr>
        <tr class="who">
            <td colspan="4" class="rtl">ادرس گیرنده: <span class="val">{{ $sale->delivery_address ?: $sale->customer->address }}</span></td>
            <td colspan="3" class="rtl">اسم شرکت: <span class="val">{{ $sale->customer->company }}</span></td>
        </tr>

    </table>

    {{-- the lines: on a long bill the heading comes again on every page, and no line is cut in two --}}
    <table class="bill items">
        <colgroup>
            <col style="width:15.4%"><col style="width:12.5%"><col style="width:8.1%"><col style="width:8.1%">
            <col style="width:25.1%"><col style="width:23.6%"><col style="width:7.2%">
        </colgroup>
        <thead>
        <tr class="head">
            <td>جمله شد</td>
            <td>قیمت</td>
            <td>تعداد</td>
            <td>واحد</td>
            <td colspan="2">تفصیلات</td>
            <td>شماره</td>
        </tr>
        </thead>
        <tbody>

        @for ($i = 0; $i < $rows; $i++)
            @php
                $line = $sale->lines[$i] ?? null;
            @endphp
            <tr class="line">
                @if ($line)
                    <td><div class="money"><span>{{ $symbol }}</span><span>{{ Num::format($line->total, 2, true) }}</span></div></td>
                    <td><div class="money"><span>{{ $symbol }}</span><span>{{ Num::format($line->price, 6, true) }}</span></div></td>
                    <td class="c">{{ qty($line->qty) }}</td>
                    <td class="c" dir="auto">{{ $unit($line) }}</td>
                    <td colspan="2">
                        <div class="split">
                            <span class="en">{{ $line->description ?: $line->item->code }}</span>
                            <span dir="rtl">{{ $line->item->name }}{{ $line->item->packing ? ' '.$line->item->packing : '' }}</span>
                        </div>
                    </td>
                @else
                    <td></td><td></td><td></td><td></td><td colspan="2"></td>
                @endif
                <td class="c">{{ $i + 1 }}</td>
            </tr>
        @endfor
        </tbody>

        @php
            $sums = [];
            if (! Num::isZero($sale->discount)) {
                $sums[] = ['تخفیف', $sale->discount];
            }
            $sums[] = ['مجموع شد', $sale->total];
            $sums[] = ['رسید', $sale->received];
            $sums[] = ['باقی مانده', $sale->previous_balance];
            $sums[] = ['مجموع کل', $grand];
            $signRows = count($sums) - 1;
        @endphp
        <tbody class="sums">
        @foreach ($sums as [$label, $amount])
            <tr class="sum @if ($loop->first) thick-t @endif">
                <td><div class="money"><span>{{ $symbol }}</span><span>{{ Num::format($amount, 2, true) }}</span></div></td>
                <td class="label">{{ $label }}</td>
                @if ($loop->first)
                    <td colspan="5" rowspan="{{ $signRows }}" class="sign">@if (\App\Models\User::signs($maker = \App\Models\User::maker($sale)))امضا / مهر @include('partials.signature', ['maker' => $maker, 'inline' => true])@endif</td>
                @elseif ($loop->last)
                    <td colspan="5" class="sign">شماره ترانسپورت: <span class="val" dir="ltr">{{ $sale->transport_no }}</span>@if ($sale->driver) <span class="val"> · {{ $sale->driver }}</span>@endif</td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>

    @if (setting('invoice_note'))
        <div class="foot-note">{{ setting('invoice_note') }}</div>
    @endif
</div>
</body>
</html>
