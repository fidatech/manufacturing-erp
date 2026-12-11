/*
 * PDF of a printed paper, made in the browser and downloaded straight away (no print window, no library).
 * A paper page opened with ?pdf=1 loads this file. The element marked data-paper is drawn by the browser itself
 * (an SVG foreignObject, so Dari and Pashto text, right-to-left lines and fonts look exactly as on screen),
 * cut into A4 pages between table rows, and written as a PDF with one picture per page. Then:
 *   - inside the hidden frame of a "PDF" button: the file goes to the page that asked for it;
 *   - opened on its own: the file is downloaded here.
 * data-paper="landscape" makes landscape pages.
 */
(function () {
    'use strict';
    var root = document.querySelector('[data-paper]') || document.body;
    var meta = document.querySelector('meta[name="pdf-name"]');
    var name = ((meta && meta.content) || document.title || 'document')
        .replace(/[\\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 120) + '.pdf';
    var landscape = root.getAttribute('data-paper') === 'landscape';
    var inFrame = window.parent && window.parent !== window;
    var SCALE = 2;                                   // pixels per CSS pixel: sharp text, small file
    var PAGE = landscape ? [297, 210] : [210, 297];  // mm
    var MARGIN = 8;                                  // mm

    document.documentElement.classList.add('is-pdf');

    var tell = function (message) { if (inFrame) window.parent.postMessage(message, window.location.origin); };

    // Phones (Android, iPhone, iPad) cannot save a PDF that lives only inside the page (a blob: address): it did not
    // download, and sharing it sent the blob: address. There the PDF goes to the server once and comes back as a
    // real file download, which saves and shares as the PDF itself. Computers save it straight away.
    var phone = /Android|iPad|iPhone|iPod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var xsrf = function () {
        var m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
        return m ? decodeURIComponent(m[1]) : '';
    };
    var savePdf = function (blob, name, store) {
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
    var store = (document.querySelector('script[data-pdf-store]') || { getAttribute: function () { return ''; } }).getAttribute('data-pdf-store');
    var hand = function (blob) {
        if (inFrame) { tell({ type: 'erp-pdf', name: name, blob: blob }); return; }
        savePdf(blob, name, store);
    };
    var fail = function (err) {
        if (window.console) console.error(err);
        tell({ type: 'erp-pdf-failed' });
        if (!inFrame) window.print();
    };

    // ---- 1. the page's styles, with fonts and pictures written inside (a drawn SVG may not load files) ----
    var asDataUrl = function (url) {
        return fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.blob() : null; }).then(function (blob) {
            if (!blob) return url;
            return new Promise(function (resolve) {
                var reader = new FileReader();
                reader.onload = function () { resolve(reader.result); };
                reader.onerror = function () { resolve(url); };
                reader.readAsDataURL(blob);
            });
        }).catch(function () { return url; });
    };
    var usedFamilies = null;
    var usedFont = function (css, url) {
        if (!usedFamilies) {
            usedFamilies = {};
            [root].concat(Array.prototype.slice.call(root.querySelectorAll('*'))).forEach(function (el) {
                getComputedStyle(el).fontFamily.split(',').forEach(function (f) { usedFamilies[f.trim().replace(/['"]/g, '').toLowerCase()] = true; });
            });
        }
        var at = css.lastIndexOf('@font-face', css.indexOf(url));
        var block = at >= 0 ? css.slice(at, css.indexOf('}', css.indexOf(url)) + 1) : '';
        var family = (/font-family\s*:\s*['"]?([^;'"]+)/i.exec(block) || [])[1];
        return !family || !!usedFamilies[family.trim().toLowerCase()];
    };
    var inlineUrls = function (css, base) {
        var found = [];
        css.replace(/url\(\s*(['"]?)([^'")]+)\1\s*\)/g, function (all, q, url) {
            if (!/^data:/.test(url) && !/^#/.test(url) && found.indexOf(url) < 0) found.push(url);
            return all;
        });
        // fonts that are in use and small pictures; other files are left out
        found = found.filter(function (url) { return /\.(woff2?|ttf|otf)(\?|#|$)/i.test(url) ? usedFont(css, url) : /\.(svg|png|jpe?g|webp)(\?|#|$)/i.test(url); });
        return Promise.all(found.map(function (url) {
            return asDataUrl(new URL(url, base).toString()).then(function (data) { return [url, data]; });
        })).then(function (pairs) {
            pairs.forEach(function (p) { css = css.split(p[0]).join(p[1]); });
            return css;
        });
    };
    var styles = function () {
        var parts = Array.prototype.map.call(document.querySelectorAll('style, link[rel="stylesheet"]'), function (node) {
            if (node.tagName === 'STYLE') return inlineUrls(node.textContent, window.location.href);
            return fetch(node.href, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : ''; })
                .then(function (css) { return inlineUrls(css, node.href); }).catch(function () { return ''; });
        });
        return Promise.all(parts).then(function (all) { return all.join('\n'); });
    };

    // icons drawn from the shared sprite (<use href="icons.svg#s-box">) are copied into the paper itself
    var sprite = function () {
        var use = root.querySelector('use[href*="#"]');
        if (!use) return Promise.resolve('');
        var file = use.getAttribute('href').split('#')[0];
        return fetch(file, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : ''; }).catch(function () { return ''; });
    };

    // Safari's engine (every browser on iPhone and iPad, and Safari on a Mac), not Chrome or Edge
    var webkit = /AppleWebKit/.test(navigator.userAgent) && !/Chrome|Chromium|CriOS|Edg|OPR|Android/.test(navigator.userAgent)
        || /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    // ---- 2. the paper as a picture: the browser draws it inside an SVG ----
    var draw = function (parts) {
        var css = parts[0], icons = parts[1];
        var width = Math.ceil(root.getBoundingClientRect().width);
        var height = Math.ceil(root.scrollHeight);
        var clone = root.cloneNode(true);
        var from = root.querySelectorAll('input, textarea');
        clone.querySelectorAll('input, textarea').forEach(function (el, i) {
            if (el.tagName === 'TEXTAREA') el.textContent = from[i].value; else el.setAttribute('value', from[i].value);
        });
        clone.querySelectorAll('use[href*="#"]').forEach(function (u) { u.setAttribute('href', '#' + u.getAttribute('href').split('#')[1]); });
        clone.style.margin = '0';
        clone.style.width = width + 'px';
        var html = document.documentElement;
        var defs = icons ? icons.replace(/^[\s\S]*?<svg[^>]*>/, '<svg xmlns="http://www.w3.org/2000/svg" style="display:none">') : '';
        // the page's own body font and colour (the drawing has no <body> of its own)
        var body = getComputedStyle(document.body);
        var look = ['font-family', 'font-size', 'font-weight', 'line-height', 'color', 'letter-spacing'].map(function (k) {
            return k + ':' + body.getPropertyValue(k).replace(/"/g, "'");
        }).join(';');
        var wrap = '<div xmlns="http://www.w3.org/1999/xhtml" class="is-pdf" dir="' + (html.getAttribute('dir') || 'ltr') + '" lang="' + (html.getAttribute('lang') || '') + '" style="margin:0;background:#fff;width:' + width + 'px;' + look + '">'
            + '<style>' + css.replace(/<\/style/gi, '<\\/style') + '\nhtml,body{background:#fff!important}</style>'
            + defs + new XMLSerializer().serializeToString(clone) + '</div>';
        var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + width + '" height="' + height + '"><foreignObject x="0" y="0" width="100%" height="100%">' + wrap + '</foreignObject></svg>';
        return new Promise(function (resolve, reject) {
            var img = new Image();
            img.onload = function () {
                var canvas = document.createElement('canvas');
                canvas.width = width * SCALE;
                canvas.height = height * SCALE;
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                // Safari (iPhone, iPad, Mac) draws the SVG before the pictures inside it have loaded, so the logo,
                // the QR code and the signatures came out empty. There each picture is painted again from the page
                // itself, where it is already loaded, at the same place ('multiply', so white around it shows nothing).
                if (webkit) {
                    var at = root.getBoundingClientRect();
                    ctx.globalCompositeOperation = 'multiply';
                    Array.prototype.forEach.call(root.querySelectorAll('img'), function (pic) {
                        var r = pic.getBoundingClientRect();
                        if (!pic.complete || !pic.naturalWidth || !r.width || !r.height || getComputedStyle(pic).visibility === 'hidden') return;
                        try { ctx.drawImage(pic, (r.left - at.left) * SCALE, (r.top - at.top) * SCALE, r.width * SCALE, r.height * SCALE); } catch (err) { /* a picture that cannot be painted is left out */ }
                    });
                    ctx.globalCompositeOperation = 'source-over';
                }
                resolve({ canvas: canvas, width: width, height: height });
            };
            img.onerror = function () { reject(new Error('The paper could not be drawn.')); };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
        });
    };

    // ---- 3. A4 pages, cut between table rows or blocks, never through a line of text ----
    var cuts = function (picture) {
        var top = root.getBoundingClientRect().top;
        var pageHeight = picture.width * (PAGE[1] - 2 * MARGIN) / (PAGE[0] - 2 * MARGIN);
        var edges = Array.prototype.map.call(root.querySelectorAll('tr, .paper-sign, .no-break, p, h1, h2, h3, h4, h5, li, .card'), function (el) {
            return el.getBoundingClientRect().bottom - top;
        });
        var pages = [];
        var start = 0;
        while (picture.height - start > pageHeight + 1) {
            var limit = start + pageHeight;
            var best = start;
            edges.forEach(function (edge) { if (edge > start + pageHeight * 0.5 && edge <= limit && edge > best) best = edge; });
            var end = best > start ? best : limit;
            pages.push([start, end]);
            start = end;
        }
        pages.push([start, picture.height]);
        return pages;
    };
    var jpegs = function (picture, pages) {
        return Promise.all(pages.map(function (p) {
            var c = document.createElement('canvas');
            c.width = picture.canvas.width;
            c.height = Math.max(1, Math.round((p[1] - p[0]) * SCALE));
            var ctx = c.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, c.width, c.height);
            ctx.drawImage(picture.canvas, 0, Math.round(p[0] * SCALE), c.width, c.height, 0, 0, c.width, c.height);
            return new Promise(function (resolve) {
                c.toBlob(function (blob) {
                    blob.arrayBuffer().then(function (buf) { resolve({ data: new Uint8Array(buf), w: c.width, h: c.height }); });
                }, 'image/jpeg', 0.92);
            });
        }));
    };

    // ---- 4. a small PDF: one JPEG picture per A4 page ----
    var pdf = function (images) {
        var enc = new TextEncoder();
        var chunks = [];
        var length = 0;
        var offsets = [];
        var put = function (part) { var bytes = typeof part === 'string' ? enc.encode(part) : part; chunks.push(bytes); length += bytes.length; };
        var mm = 72 / 25.4;
        var pw = PAGE[0] * mm, ph = PAGE[1] * mm, m = MARGIN * mm;
        var obj = function (n, body) { offsets[n] = length; put(n + ' 0 obj\n'); body(); put('\nendobj\n'); };
        put('%PDF-1.4\n');
        obj(1, function () { put('<< /Type /Catalog /Pages 2 0 R >>'); });
        obj(2, function () { put('<< /Type /Pages /Kids [' + images.map(function (img, i) { return (3 + i * 3) + ' 0 R'; }).join(' ') + '] /Count ' + images.length + ' >>'); });
        images.forEach(function (img, i) {
            var n = 3 + i * 3;
            var w = pw - 2 * m;
            var h = w * img.h / img.w;
            var content = 'q ' + w.toFixed(2) + ' 0 0 ' + h.toFixed(2) + ' ' + m.toFixed(2) + ' ' + (ph - m - h).toFixed(2) + ' cm /Im' + i + ' Do Q';
            obj(n, function () {
                put('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' + pw.toFixed(2) + ' ' + ph.toFixed(2) + '] /Resources << /XObject << /Im' + i + ' ' + (n + 2) + ' 0 R >> >> /Contents ' + (n + 1) + ' 0 R >>');
            });
            obj(n + 1, function () { put('<< /Length ' + content.length + ' >>\nstream\n' + content + '\nendstream'); });
            obj(n + 2, function () {
                put('<< /Type /XObject /Subtype /Image /Width ' + img.w + ' /Height ' + img.h + ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' + img.data.length + ' >>\nstream\n');
                put(img.data);
                put('\nendstream');
            });
        });
        var total = 3 + images.length * 3;
        var xref = length;
        put('xref\n0 ' + total + '\n0000000000 65535 f \n');
        for (var i = 1; i < total; i++) put(String(offsets[i]).padStart(10, '0') + ' 00000 n \n');
        put('trailer\n<< /Size ' + total + ' /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF');
        return new Blob(chunks, { type: 'application/pdf' });
    };

    var start = function () {
        (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve())
            // every picture on the paper loaded and ready to paint first (logo, QR code, signatures)
            .then(function () {
                return Promise.all(Array.prototype.map.call(root.querySelectorAll('img'), function (pic) {
                    var ready = pic.complete ? Promise.resolve() : new Promise(function (done) { pic.addEventListener('load', done); pic.addEventListener('error', done); });
                    return ready.then(function () { return pic.decode ? pic.decode().catch(function () {}) : null; });
                }));
            })
            .then(function () { return Promise.all([styles(), sprite()]); })
            .then(draw)
            .then(function (picture) { return jpegs(picture, cuts(picture)); })
            .then(function (images) { hand(pdf(images)); })
            .catch(fail);
    };
    if (document.readyState === 'complete') start(); else window.addEventListener('load', start);
})();
