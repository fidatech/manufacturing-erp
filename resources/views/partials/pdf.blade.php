{{-- A paper opened with ?pdf=1 turns itself into a PDF file and downloads it (public/js/pdf.js). --}}
@if (request()->boolean('pdf'))
<meta name="pdf-name" content="{{ $pdfName ?? ($title ?? __('Document')) }}">
<style>html.is-pdf body{background:#fff!important;padding:0!important}.is-pdf [data-paper]{border:0!important;border-radius:0!important;box-shadow:none!important;margin:0!important}</style>
<script src="{{ asset_v('js/pdf.js') }}" defer></script>
@endif
