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

    // ---- the PDF of this paper, made once in a hidden frame (?pdf=1) and kept for Download and Share ----
    var made = null;   // Promise of { blob, name }
    var madeNow = null;   // { blob, name } once ready
    var makePdf = function () {
        if (made) return made;
        var url = new URL(window.location.href);
        url.searchParams.set('pdf', '1');
        made = new Promise(function (resolve, reject) {
            var frame = document.createElement('iframe');
            frame.setAttribute('aria-hidden', 'true');
            frame.tabIndex = -1;
            frame.style.cssText = 'position:fixed;left:-12000px;top:0;width:1000px;height:1400px;border:0;opacity:0;pointer-events:none';
            var end = function () { window.removeEventListener('message', got); clearTimeout(timer); setTimeout(function () { frame.remove(); }, 500); };
            var got = function (m) {
                if (m.origin !== window.location.origin || m.source !== frame.contentWindow || !m.data || !m.data.type) return;
                if (m.data.type === 'erp-pdf' && m.data.blob) {
                    end();
                    madeNow = { blob: m.data.blob, name: m.data.name || 'document.pdf' };
                    resolve(madeNow);
                } else if (m.data.type === 'erp-pdf-failed') {
                    end();
                    reject(new Error('failed'));
                }
            };
            var timer = setTimeout(function () { end(); reject(new Error('slow')); }, 120000);
            window.addEventListener('message', got);
            frame.src = url.toString();
            document.body.appendChild(frame);
        });
        made.catch(function () { made = null; });
        return made;
    };
    var pdfUrl = function () { var u = new URL(window.location.href); u.searchParams.set('pdf', '1'); return u.toString(); };

    var working = function (button, on) {
        if (!button) return;
        if (on) {
            if (!button.hasAttribute('data-label')) button.setAttribute('data-label', button.innerHTML);
            button.disabled = true;
            button.innerHTML = button.getAttribute('data-busy') || button.innerHTML;
        } else {
            button.disabled = false;
            if (button.hasAttribute('data-label')) button.innerHTML = button.getAttribute('data-label');
        }
    };

    window.erpDownloadPdf = function (button) {
        if (button && button.disabled) return;
        working(button, true);
        makePdf().then(function (pdf) { return save(pdf.blob, pdf.name); })
            .then(function () { working(button, false); }, function () { working(button, false); window.location.href = pdfUrl(); });
    };

    // ---- Share: the phone's own share menu with the PDF file itself (WhatsApp, Telegram, mail ...) ----
    // The browser's share button shares the page's address; this one shares the file. The phone opens its
    // share menu only straight after a tap, so the PDF is made beforehand (as soon as the paper opens).
    var shareFile = function (pdf) {
        var file = new File([pdf.blob], pdf.name, { type: 'application/pdf' });
        return navigator.canShare && navigator.canShare({ files: [file] }) ? file : null;
    };
    window.erpSharePdf = function (button) {
        if (madeNow) {
            var file = shareFile(madeNow);
            if (!file) { save(madeNow.blob, madeNow.name); return; }   // this browser cannot share files: download it
            navigator.share({ files: [file] }).catch(function (err) {
                if (err && err.name !== 'AbortError') save(madeNow.blob, madeNow.name);
            });
            return;
        }
        // not ready yet: make it, then the next tap shares it
        working(button, true);
        makePdf().then(function () {
            working(button, false);
            if (button) {
                button.classList.add('is-ready');
                var ready = button.getAttribute('data-ready');
                if (ready) button.querySelector('span').textContent = ready;
            }
        }, function () { working(button, false); window.location.href = pdfUrl(); });
    };

    var startShare = function () {
        var button = document.querySelector('[data-paper-share]');
        if (!button || inFrame) return;
        var canFiles = !!(navigator.share && navigator.canShare && window.File) &&
            (function () { try { return navigator.canShare({ files: [new File(['%PDF-'], 'x.pdf', { type: 'application/pdf' })] }); } catch (e) { return false; } })();
        if (!canFiles) return;   // no file sharing here: Download is the way
        button.hidden = false;
        if (phone) makePdf().catch(function () { /* made on the tap instead */ });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startShare); else startShare();

    window.erpBack = function () {
        if (window.history.length > 1 && document.referrer && new URL(document.referrer).origin === window.location.origin) {
            window.history.back();
        } else {
            window.location.href = '/';
        }
    };

    // ---- the paper fits the screen ----
    // A paper keeps its own A4 layout (the one printed and put in the PDF) and is scaled down as a whole
    // on a narrow screen, like a PDF viewer: nothing squashed, nothing cut off; pinch to zoom in.
    var paper = null;
    var natural = 0;
    var fit = function () {
        if (!paper || inFrame) return;
        if (!natural) {
            var max = parseFloat(getComputedStyle(paper).maxWidth);
            natural = isFinite(max) && max > 0 ? max : paper.scrollWidth;
        }
        var room = document.documentElement.clientWidth - (window.innerWidth <= 640 ? 16 : 40);
        var scale = Math.min(1, room / natural);
        paper.style.width = natural + 'px';
        paper.style.maxWidth = 'none';
        paper.style.zoom = scale < 0.999 ? String(Math.round(scale * 1000) / 1000) : '';
    };
    var startFit = function () {
        paper = document.querySelector('[data-paper]');
        if (!paper) return;
        fit();
        window.addEventListener('resize', fit);
        window.addEventListener('orientationchange', fit);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startFit); else startFit();

    // opened with ?autoprint=1 (the Print button of a phone): the print window opens once the paper is ready;
    // the Print button on top stays for when the phone wants a tap first
    if (!inFrame && new URL(window.location.href).searchParams.get('autoprint') === '1') {
        window.addEventListener('load', function () {
            var u = new URL(window.location.href);
            u.searchParams.delete('autoprint');
            window.history.replaceState(null, '', u.toString());
            (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()).then(function () {
                setTimeout(function () { window.print(); }, 300);
            });
        });
    }
})();
