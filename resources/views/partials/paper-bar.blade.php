{{-- The buttons on top of every paper: Download PDF (saved straight away), Print (public/js/paper.js). --}}
<button type="button" data-paper-download data-busy="{{ __('Making the PDF…') }}" onclick="erpDownloadPdf(this)">{{ __('Download PDF') }}</button>
<button type="button" onclick="window.print()">{{ __('Print') }}</button>
