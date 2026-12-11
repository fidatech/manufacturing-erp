{{-- A paper opened with ?pdf=1 turns itself into a PDF file and downloads it (public/js/pdf.js). --}}
@if (request()->boolean('pdf'))
<meta name="pdf-name" content="{{ $pdfName ?? ($title ?? __('Document')) }}">
<style>html.is-pdf body{background:#fff!important;padding:0!important}.is-pdf [data-paper]{border:0!important;border-radius:0!important;box-shadow:none!important;margin:0!important}</style>
<script src="{{ asset_v('js/pdf.js') }}" data-pdf-store="{{ route('papers.pdf.store') }}" defer></script>
@else
<script>
// iPhone and iPad print every web page with its address and date on it, whatever the page says.
// There the paper's own Print button makes the PDF instead, which is printed from the share button with no address.
(function () {
    var apple = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (!apple || (window.parent && window.parent !== window)) return;
    window.print = function () {
        var u = new URL(window.location.href);
        u.searchParams.set('pdf', '1');
        window.location.href = u.toString();
    };
})();
</script>
@endif
