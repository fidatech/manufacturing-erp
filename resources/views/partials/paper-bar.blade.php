{{--
    The toolbar on top of every paper (bill, delivery note, receipt, statement, report): Back, the paper's name,
    other papers of the same record, Download PDF (saved straight away) and Print (public/js/paper.js).
    Pinned to the top; on a phone the buttons keep their icons and the shortest words. Never printed, never in the PDF.
    $back: where Back goes; $paperTitle: the name shown; $links: [label => address] of other papers.
--}}
@php
    $icons = [
        'back' => '<path d="M15 18l-6-6 6-6"/>',
        'download' => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M5 21h14"/>',
        'print' => '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
        'share' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4"/><path d="M15.4 6.5l-6.8 4"/>',
        'paper' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
    ];
    $svg = fn ($name) => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$icons[$name].'</svg>';
@endphp
<style>
@media screen{body{padding:0 0 28px!important}}
.ptool{position:sticky;top:0;z-index:50;display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0 0 18px;padding:10px 16px;background:rgba(255,255,255,.96);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);border-bottom:1px solid #e5e7eb;box-shadow:0 1px 8px rgba(15,23,42,.06);font:600 14px/1.2 system-ui,-apple-system,'Segoe UI',Tahoma,Arial,sans-serif;color:#111827}
.ptool a,.ptool button{display:inline-flex;align-items:center;gap:6px;height:38px;padding:0 14px;border:1px solid #d1d5db;border-radius:10px;background:#fff;color:#111827;font:inherit;text-decoration:none;cursor:pointer;white-space:nowrap;transition:background .15s,border-color .15s}
.ptool a:hover,.ptool button:hover{background:#f3f4f6;border-color:#9ca3af}
.ptool .ptool-back{padding:0 10px}
.ptool .ptool-title{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:15px;padding:0 4px}
.ptool .ptool-main{background:#111827;border-color:#111827;color:#fff}
.ptool .ptool-main:hover{background:#000;border-color:#000}
.ptool button[disabled]{opacity:.65;cursor:progress}
.ptool [hidden]{display:none!important}
.ptool .ptool-share{background:#16a34a;border-color:#16a34a;color:#fff}
.ptool .ptool-share:hover{background:#15803d;border-color:#15803d}
.ptool .ptool-share.is-ready{box-shadow:0 0 0 3px rgba(22,163,74,.3)}
@media (max-width:640px){
    .ptool{margin:0 0 10px;padding:8px;gap:6px}
    .ptool a,.ptool button{height:40px;padding:0 10px;font-size:13.5px}
    .ptool .ptool-long{display:none}
    .ptool .ptool-back span{display:none}
    .ptool .ptool-back{padding:0 9px}
    .ptool .ptool-link svg{display:none}
    .ptool .ptool-print span,.ptool .ptool-main span{display:none}
    .ptool .ptool-print,.ptool .ptool-main{padding:0 12px}
    .ptool{gap:5px}
    .ptool .ptool-title{order:-1;flex-basis:100%;padding:2px 2px 4px;font-size:14px}
    .ptool .ptool-main{margin-inline-start:auto}
}
@media print{.ptool{display:none!important}}
</style>
<nav class="ptool" aria-label="{{ __('Paper') }}">
    @if (! empty($back))
        <a class="ptool-back" href="{{ $back }}" title="{{ __('Back') }}">{!! $svg('back') !!}<span>{{ __('Back') }}</span></a>
    @endif
    <span class="ptool-title" dir="auto">{{ $paperTitle ?? ($title ?? '') }}</span>
    @foreach ($links ?? [] as $label => $url)
        <a class="ptool-link" href="{{ $url }}">{!! $svg('paper') !!}<span>{{ $label }}</span></a>
    @endforeach
    <button type="button" class="ptool-print" title="{{ __('Print') }}" onclick="window.print()">{!! $svg('print') !!}<span>{{ __('Print') }}</span></button>
    {{-- shown only where the browser can share a file (phones): the PDF file itself, never the page's address --}}
    <button type="button" class="ptool-share" data-paper-share hidden data-busy="{{ __('Preparing…') }}" data-ready="{{ __('Share now') }}" onclick="erpSharePdf(this)">{!! $svg('share') !!}<span>{{ __('Share') }}</span></button>
    <button type="button" class="ptool-main" title="{{ __('Download PDF') }}" data-paper-download data-busy="{{ __('Making the PDF…') }}" onclick="erpDownloadPdf(this)">{!! $svg('download') !!}<span>{{ __('Download') }}</span><span class="ptool-long">PDF</span></button>
</nav>
