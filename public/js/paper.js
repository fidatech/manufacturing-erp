/*
 * The buttons on top of a paper (bill, delivery note, receipt, statement, report): Download PDF, Print, Back.
 * Download PDF makes the PDF of this same paper in a hidden frame (public/js/pdf.js, ?pdf=1) and saves it:
 * a computer saves it straight away; a phone (Android, iPhone, iPad) sends it to the server once and downloads
 * it back as a real file, which saves and shares as the PDF itself (a blob: address cannot be saved or shared).
 * iPhone and iPad print every web page with its address and date on it, so there Print downloads the PDF too.
 */
(function () {
    'use strict';
    var me = document.currentScript;
    var store = me ? me.getAttribute('data-pdf-store') : '';
    var apple = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var phone = apple || /Android/i.test(navigator.userAgent);
    var inFrame = window.parent && window.parent !== window;

    var xsrf = function () {
        var m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
        return m ? decodeURIComponent(m[1]) : '';
    };
    var save = function (blob, name) {
        var direct = function () {
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = name || 'document.pdf';
            document.body.appendChild(a);
            a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 4000);
        };
        if (!phone || !store || !window.fetch) { direct(); return Promise.resolve(); }
        return fetch(store, {
            method: 'POST', credentials: 'same-origin', body: blob,
            headers: { 'Content-Type': 'application/pdf', 'Accept': 'application/json', 'X-File-Name': encodeURIComponent(name || 'document.pdf'), 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { if (!r.ok) throw new Error('PDF not kept: ' + r.status); return r.json(); })
          .then(function (d) { window.location.href = d.url; })
          .catch(function (err) { if (window.console) console.error(err); direct(); });
    };

    var busy = false;
    window.erpDownloadPdf = function (button) {
        if (busy) return;
        busy = true;
        var label = button ? button.innerHTML : '';
        if (button) { button.disabled = true; button.innerHTML = button.getAttribute('data-busy') || label; }
        var url = new URL(window.location.href);
        url.searchParams.set('pdf', '1');
        var frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        frame.style.cssText = 'position:fixed;left:-12000px;top:0;width:1000px;height:1400px;border:0;opacity:0;pointer-events:none';
        var done = function () {
            busy = false;
            window.removeEventListener('message', got);
            clearTimeout(timer);
            if (button) { button.disabled = false; button.innerHTML = label; }
            setTimeout(function () { frame.remove(); }, 500);
        };
        var got = function (m) {
            if (m.origin !== window.location.origin || m.source !== frame.contentWindow || !m.data || !m.data.type) return;
            if (m.data.type === 'erp-pdf' && m.data.blob) {
                save(m.data.blob, m.data.name).then(done, done);
            } else if (m.data.type === 'erp-pdf-failed') {
                done();
                window.location.href = url.toString();   // the paper makes its PDF on its own
            }
        };
        var timer = setTimeout(function () { done(); window.location.href = url.toString(); }, 120000);
        window.addEventListener('message', got);
        frame.src = url.toString();
        document.body.appendChild(frame);
    };

    window.erpBack = function () {
        if (window.history.length > 1 && document.referrer && new URL(document.referrer).origin === window.location.origin) {
            window.history.back();
        } else {
            window.location.href = '/';
        }
    };

    if (apple && !inFrame) {
        window.print = function () { window.erpDownloadPdf(document.querySelector('[data-paper-download]')); };
    }
})();
