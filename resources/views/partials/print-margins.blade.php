{{--
    Printed papers carry no page address, date or title from the browser.
    Chrome and Edge write those into the page margins ("Headers and footers"), so the browser gets no margin
    (@page margin 0) and the paper makes its own: blank space at the sides, and a blank band at the top and
    bottom of every printed page (a table head and foot, which browsers repeat on each page). The bands are
    put in only while printing, so the screen and the PDF button are not touched.
    $margin: the blank space in millimetres (default 10).
--}}
@php $margin = (int) ($margin ?? 10); @endphp
<style>
@page{size:A4;margin:0}
@media print{
    html,body{margin:0!important}
    body{padding:0 {{ $margin }}mm!important}
    table.print-frame{width:100%;border-collapse:collapse;border:0;margin:0}
    table.print-frame>thead>tr>td,table.print-frame>tfoot>tr>td,table.print-frame>tbody>tr>td{padding:0;border:0}
    .print-frame-band{height:{{ $margin }}mm}
    [data-paper]{zoom:1!important;width:auto!important;max-width:none!important}
    /* printed, a paper is only as tall as what is on it: a printer or phone with its own paper size and margins
       (iPhone, Letter paper) has less room than one A4 page, and a one-page-tall paper spilled on to an empty page */
    [data-paper]{aspect-ratio:auto!important;min-height:0!important;height:auto!important}
    .foot-note,.note{margin-top:18px!important}
}
</style>
<script>
(function () {
    // wrap everything on the page in the frame just before printing, and take it away after
    var frame = null;
    window.addEventListener('beforeprint', function () {
        if (frame || !document.body) return;
        frame = document.createElement('table');
        frame.className = 'print-frame';
        frame.innerHTML = '<thead><tr><td><div class="print-frame-band"></div></td></tr></thead><tbody><tr><td></td></tr></tbody><tfoot><tr><td><div class="print-frame-band"></div></td></tr></tfoot>';
        var cell = frame.querySelector('tbody td');
        Array.prototype.slice.call(document.body.childNodes).forEach(function (node) {
            if (node.nodeName !== 'SCRIPT') cell.appendChild(node);
        });
        document.body.insertBefore(frame, document.body.firstChild);
    });
    window.addEventListener('afterprint', function () {
        if (!frame) return;
        var cell = frame.querySelector('tbody td');
        while (cell.firstChild) document.body.insertBefore(cell.firstChild, frame);
        frame.remove();
        frame = null;
    });
})();
</script>
