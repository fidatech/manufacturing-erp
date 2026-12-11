// ERP core script. Plain JavaScript: no jQuery, no Bootstrap JS, no plugins.
// Source file. public/js/app.js is generated from it by: php tools/build-assets.php
// Write comments on their own lines, starting with two slashes.
(function () {
    'use strict';

    var root = document.documentElement;
    var body = document.body;
    var ERP = (window.ERP = {});
    var SPRITE = root.getAttribute('data-icons') || '/icons.svg';
    var T = window.ERP_TEXT || {};

    var $ = function (sel, scope) { return (scope || document).querySelector(sel); };
    var $$ = function (sel, scope) { return Array.prototype.slice.call((scope || document).querySelectorAll(sel)); };
    var mq = function (q) { return window.matchMedia(q).matches; };
    var appMode = function () { return mq('(max-width: 991.98px)'); };
    var phone = function () { return mq('(max-width: 767.98px)'); };

    ERP.escape = function (s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    };
    ERP.icon = function (id, cls) {
        return '<i class="fi ' + (cls || '') + '"><svg aria-hidden="true"><use href="' + SPRITE + '#' + id + '"/></svg></i>';
    };
    function setIcon(el, id) {
        var use = el && $('use', el);
        if (use) use.setAttribute('href', SPRITE + '#' + id);
    }

    // ---------------------------------------------------------------- settings
    var settings = {};
    try { settings = JSON.parse(localStorage.getItem('erp.ui') || '{}'); } catch (e) { settings = {}; }
    function save() {
        try { localStorage.setItem('erp.ui', JSON.stringify(settings)); } catch (e) { return; }
    }
    function theme() { return root.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light'; }
    function syncTheme() {
        $$('[data-theme-toggle]').forEach(function (b) { setIcon(b, theme() === 'dark' ? 's-sun' : 's-moon'); });
    }
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-theme-toggle]')) return;
        settings.theme = theme() === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-bs-theme', settings.theme);
        save();
        syncTheme();
    });

    // ----------------------------------------------------------------- sidebar
    function toggleLayout() {
        settings.layout = root.getAttribute('data-layout') === 'collapsed' ? 'vertical' : 'collapsed';
        root.setAttribute('data-layout', settings.layout);
        save();
    }
    function closeDrawer() { body.classList.remove('sidebar-open'); }
    document.addEventListener('click', function (e) {
        var t = e.target;
        if (t.closest('#sidebarToggle')) {
            if (appMode()) body.classList.toggle('sidebar-open'); else toggleLayout();
        } else if (t.closest('#sidebarPin')) {
            toggleLayout();
        } else if (t.closest('#tabMenu')) {
            body.classList.add('sidebar-open');
        } else if (t.closest('#sidebarBackdrop')) {
            closeDrawer();
        } else if (t.closest('#appBack')) {
            var same = false;
            try { same = !!document.referrer && new URL(document.referrer).origin === location.origin; } catch (err) { same = false; }
            if (history.length > 1 && same) history.back(); else location.href = root.getAttribute('data-home') || '/';
        }
    });

    // ---------------------------------------------------------------- collapse
    function setCollapse(link, open) {
        var target = $(link.getAttribute('data-bs-target') || link.getAttribute('href'));
        if (!target) return;
        target.classList.toggle('show', open);
        link.setAttribute('aria-expanded', open ? 'true' : 'false');
        var item = link.closest('.menu-item');
        if (item) item.classList.toggle('open', open);
    }
    document.addEventListener('click', function (e) {
        var link = e.target.closest('[data-bs-toggle="collapse"]');
        if (!link) return;
        e.preventDefault();
        var open = link.getAttribute('aria-expanded') !== 'true';
        var menu = link.closest('#sidebarMenu');
        // the sidebar is an accordion: one open group at a time
        if (menu && open) {
            $$('[data-bs-toggle="collapse"][aria-expanded="true"]', menu).forEach(function (other) { setCollapse(other, false); });
        }
        setCollapse(link, open);
    });

    // --------------------------------------------------------------- dropdowns
    function closeDropdowns(except) {
        $$('.dropdown-menu.show').forEach(function (menu) {
            if (menu === except) return;
            menu.classList.remove('show');
            // a bottom sheet was moved to <body>: put it back next to its button
            if (menu._home) { menu._home.appendChild(menu); menu._home = null; }
            var toggle = $('[data-bs-toggle="dropdown"]', menu.parentNode);
            if (toggle) { toggle.classList.remove('show'); toggle.setAttribute('aria-expanded', 'false'); }
        });
        if (!except) $$('.sheet-backdrop').forEach(function (b) { b.remove(); });
    }
    document.addEventListener('click', function (e) {
        var toggle = e.target.closest('[data-bs-toggle="dropdown"]');
        if (toggle) {
            e.preventDefault();
            var menu = $('.dropdown-menu', toggle.parentNode);
            if (!menu) return;
            var open = !menu.classList.contains('show');
            closeDropdowns();
            if (open) {
                menu.setAttribute('data-bs-popper', 'static');
                menu.classList.add('show');
                toggle.classList.add('show');
                toggle.setAttribute('aria-expanded', 'true');
                // on phones and tablets the menu is a bottom sheet. It moves to <body>
                // because the blurred top bar would otherwise trap its fixed position.
                if (appMode()) {
                    var back = document.createElement('div');
                    back.className = 'sheet-backdrop';
                    body.appendChild(back);
                    menu._home = menu.parentNode;
                    body.appendChild(menu);
                }
            }
            return;
        }
        var inside = e.target.closest('.dropdown-menu.show');
        if (inside && inside.getAttribute('data-bs-auto-close') === 'outside' && !e.target.closest('a, button[type="submit"]')) return;
        closeDropdowns();
    });

    // ------------------------------------------------------------------ modals
    ERP.showModal = function (modal) {
        if (typeof modal === 'string') modal = $(modal);
        if (!modal) return;
        closeDropdowns();
        var back = document.createElement('div');
        back.className = 'modal-backdrop fade';
        body.appendChild(back);
        modal._back = back;
        modal.style.display = 'block';
        modal.removeAttribute('aria-hidden');
        body.classList.add('modal-open');
        // force a reflow so the fade transition runs
        void modal.offsetWidth;
        modal.classList.add('show');
        back.classList.add('show');
        var focus = $('[autofocus], input:not([type="hidden"]), .btn-primary, .btn', modal);
        if (focus) focus.focus();
        modal.dispatchEvent(new CustomEvent('erp:shown'));
    };
    ERP.hideModal = function (modal) {
        if (!modal || !modal.classList.contains('show')) return;
        modal.classList.remove('show');
        if (modal._back) modal._back.classList.remove('show');
        setTimeout(function () {
            modal.style.display = '';
            modal.setAttribute('aria-hidden', 'true');
            if (modal._back) { modal._back.remove(); modal._back = null; }
            if (!$('.modal.show')) body.classList.remove('modal-open');
            modal.dispatchEvent(new CustomEvent('erp:hidden'));
        }, 160);
    };
    document.addEventListener('click', function (e) {
        var open = e.target.closest('[data-bs-toggle="modal"]');
        if (open) { e.preventDefault(); closeDrawer(); ERP.showModal(open.getAttribute('data-bs-target')); return; }
        var dismiss = e.target.closest('[data-bs-dismiss="modal"]');
        if (dismiss) { ERP.hideModal(dismiss.closest('.modal')); return; }
        if (e.target.classList && e.target.classList.contains('modal')) ERP.hideModal(e.target);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var modals = $$('.modal.show');
        if (modals.length) ERP.hideModal(modals[modals.length - 1]);
        else if ($('.dropdown-menu.show')) closeDropdowns();
        else closeDrawer();
    });

    // -------------------------------------------------------------------- tabs
    document.addEventListener('click', function (e) {
        var tab = e.target.closest('[data-bs-toggle="tab"]');
        if (!tab) return;
        e.preventDefault();
        var pane = $(tab.getAttribute('data-bs-target') || tab.getAttribute('href'));
        if (!pane) return;
        $$('[data-bs-toggle="tab"]', tab.closest('.nav')).forEach(function (t) { t.classList.toggle('active', t === tab); });
        $$('.tab-pane', pane.parentNode).forEach(function (p) {
            p.classList.toggle('active', p === pane);
            p.classList.toggle('show', p === pane);
        });
    });

    // ------------------------------------------------------------------ toasts
    ERP.toast = function (message, type) {
        var box = $('#toasts');
        if (!box) { box = document.createElement('div'); box.id = 'toasts'; box.className = 'erp-toasts'; body.appendChild(box); }
        type = type || 'success';
        var ico = { success: 's-circle-check', danger: 's-circle-xmark', warning: 's-triangle-exclamation', info: 's-circle-info' }[type] || 's-circle-info';
        var el = document.createElement('div');
        el.className = 'erp-toast is-' + type;
        el.setAttribute('role', 'status');
        el.innerHTML = ERP.icon(ico) + '<span>' + ERP.escape(message) + '</span>';
        box.appendChild(el);
        setTimeout(function () { el.classList.add('is-out'); setTimeout(function () { el.remove(); }, 250); }, type === 'danger' ? 6000 : 3200);
    };
    $$('[data-toast]').forEach(function (el) { ERP.toast(el.textContent.trim(), el.getAttribute('data-toast')); el.remove(); });

    // ----------------------------------------------------------------- confirm
    // <form data-confirm="Sign out?" data-confirm-text="..." data-confirm-ok="Sign out" data-confirm-style="primary">
    ERP.confirm = function (o, onOk) {
        var style = o.style || 'danger';
        var modal = document.createElement('div');
        modal.className = 'modal fade erp-confirm';
        modal.tabIndex = -1;
        modal.innerHTML = '<div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-body text-center">'
            + '<div class="erp-confirm-icon text-' + style + '">' + ERP.icon(style === 'danger' ? 's-triangle-exclamation' : 's-circle-question') + '</div>'
            + '<h5 class="mb-1">' + ERP.escape(o.title || T.confirmTitle || 'Are you sure?') + '</h5>'
            + (o.text ? '<p class="text-muted mb-0">' + ERP.escape(o.text) + '</p>' : '')
            + '<div class="d-flex gap-2 mt-4"><button type="button" class="btn btn-light-secondary flex-fill" data-bs-dismiss="modal">' + ERP.escape(T.cancel || 'Cancel') + '</button>'
            + '<button type="button" class="btn btn-' + style + ' flex-fill" data-ok>' + ERP.escape(o.ok || T.confirmOk || 'Yes') + '</button></div>'
            + '</div></div></div>';
        body.appendChild(modal);
        modal.addEventListener('erp:hidden', function () { modal.remove(); });
        $('[data-ok]', modal).addEventListener('click', function () { ERP.hideModal(modal); onOk(); });
        ERP.showModal(modal);
        $('[data-bs-dismiss]', modal).focus();
    };
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form.hasAttribute('data-confirm') && !form._confirmed) {
            e.preventDefault();
            ERP.confirm({
                title: form.getAttribute('data-confirm'), text: form.getAttribute('data-confirm-text'),
                ok: form.getAttribute('data-confirm-ok'), style: form.getAttribute('data-confirm-style'),
            }, function () { form._confirmed = true; if (form.requestSubmit) form.requestSubmit(); else form.submit(); });
            return;
        }
        // a form can be sent only once: stops double posting on slow connections
        if (form._sent) { e.preventDefault(); return; }
        form._sent = true;
        $$('button[type="submit"], button:not([type])', form).forEach(function (b) { b.classList.add('is-busy'); b.setAttribute('aria-disabled', 'true'); });
    });
    // coming back with the browser back button re-enables the form
    window.addEventListener('pageshow', function () {
        $$('form').forEach(function (f) { f._sent = false; f._confirmed = false; });
        $$('.is-busy').forEach(function (b) { b.classList.remove('is-busy'); b.removeAttribute('aria-disabled'); });
    });

    // ------------------------------------------------------- password show/hide
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-toggle-password]');
        if (!btn) return;
        var input = $('input', btn.closest('.auth-field, .input-group, .input-icon'));
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        setIcon(btn, show ? 'r-eye-slash' : 'r-eye');
    });

    // --------------------------------------------------------- command search
    var results = $('#searchResults');
    var input = $('#searchInput');
    if (results && input) {
        var index = $$('#sidebarMenu a[href]').filter(function (a) { return a.getAttribute('href').charAt(0) !== '#'; }).map(function (a) {
            var group = a.closest('.has-sub');
            var text = $('.menu-text', a);
            var use = $('.menu-icon use', group || a);
            return {
                label: (text ? text.textContent : a.textContent).trim(),
                parent: group ? $('.menu-text', group).textContent.trim() : '',
                href: a.getAttribute('href'),
                icon: use ? use.getAttribute('href').split('#')[1] : 's-file',
            };
        });
        var focus = 0;
        var render = function (q) {
            q = (q || '').trim().toLowerCase();
            var hits = index.filter(function (i) { return !q || (i.label + ' ' + i.parent).toLowerCase().indexOf(q) > -1; }).slice(0, 30);
            focus = 0;
            results.innerHTML = hits.length ? hits.map(function (h, n) {
                return '<a class="search-item ' + (n === 0 ? 'focus' : '') + '" href="' + ERP.escape(h.href) + '"><span class="si-icon">' + ERP.icon(h.icon) + '</span>'
                    + '<span><strong>' + ERP.escape(h.label) + '</strong><small>' + ERP.escape(h.parent) + '</small></span>' + ERP.icon('s-arrow-right', 'si-go') + '</a>';
            }).join('') : '<div class="search-empty">' + ERP.escape(T.noResults || 'No results') + '</div>';
        };
        $('#searchModal').addEventListener('erp:shown', function () { input.value = ''; input.focus(); render(''); });
        input.addEventListener('input', function () { render(input.value); });
        input.addEventListener('keydown', function (e) {
            var items = $$('.search-item', results);
            if (!items.length) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                focus = (focus + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                items.forEach(function (a, n) { a.classList.toggle('focus', n === focus); });
                items[focus].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter') {
                location.href = items[focus].getAttribute('href');
            }
        });
        document.addEventListener('keydown', function (e) {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); ERP.showModal('#searchModal'); }
        });
    }

    // ------------------------------------------------------- amount boxes
    // Every amount box (inputmode="decimal") accepts digits only and shows thousands
    // with commas while typing: 12500.5 becomes 12,500.5. The server removes the commas.
    ERP.formatNumber = function (value) {
        var text = String(value == null ? '' : value).replace(/[^0-9.]/g, '');
        var dot = text.indexOf('.');
        var whole = dot < 0 ? text : text.slice(0, dot);
        // only the first dot counts
        var fraction = dot < 0 ? null : text.slice(dot + 1).replace(/\./g, '');
        whole = whole.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        if (dot === 0) whole = '0';
        return fraction === null ? whole : whole + '.' + fraction;
    };
    ERP.numberInput = function (input) {
        var before = input.value;
        var caret = input.selectionStart == null ? before.length : input.selectionStart;
        // how many digits and dots are left of the caret: the caret stays after the same one
        var keep = before.slice(0, caret).replace(/[^0-9.]/g, '').length;
        var after = ERP.formatNumber(before);
        if (after === before) return;
        input.value = after;
        var position = 0;
        for (var seen = 0; position < after.length && seen < keep; position++) {
            if (/[0-9.]/.test(after.charAt(position))) seen++;
        }
        try { input.setSelectionRange(position, position); } catch (err) { return; }
    };
    var AMOUNT = 'input[inputmode="decimal"]';
    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches(AMOUNT)) ERP.numberInput(e.target);
    });

    // ------------------------------------------------ select with search box
    // <select data-search> becomes a box you can type in. No library needed.
    ERP.searchSelect = function (select) {
        if (select._ss || select.disabled) return;
        select._ss = true;
        var wrap = document.createElement('div');
        wrap.className = 'ss' + (select.classList.contains('form-select-sm') ? ' ss-sm' : '');
        var box = document.createElement('input');
        box.type = 'text';
        box.className = 'form-control ' + (select.classList.contains('is-invalid') ? 'is-invalid' : '');
        box.autocomplete = 'off';
        box.placeholder = select.options.length && !select.options[0].value ? select.options[0].text : '';
        if (select.required) { box.required = true; select.required = false; }
        if (select.id) { box.id = select.id; select.removeAttribute('id'); }
        var list = document.createElement('div');
        list.className = 'ss-list';
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(box);
        // a small cross empties the choice, when the list has an empty first line
        var clear = null;
        if (select.options.length && !select.options[0].value) {
            clear = document.createElement('button');
            clear.type = 'button';
            clear.className = 'ss-clear';
            clear.tabIndex = -1;
            clear.setAttribute('aria-label', T.cancel || 'Clear');
            clear.innerHTML = '&times;';
            wrap.appendChild(clear);
        }
        wrap.appendChild(list);
        wrap.appendChild(select);
        select.hidden = true;
        var focus = 0;
        var current = function () { var o = select.options[select.selectedIndex]; return o && o.value ? o.text : ''; };
        var close = function () { wrap.classList.remove('open', 'up'); };
        var mark = function () { wrap.classList.toggle('has-value', !!select.value); };
        var show = function (all) {
            var q = all ? '' : box.value.trim().toLowerCase();
            var html = '';
            var n = 0;
            for (var i = 0; i < select.options.length && n < 60; i++) {
                var o = select.options[i];
                if (!o.value || o.disabled || o.hidden || (q && o.text.toLowerCase().indexOf(q) < 0)) continue;
                html += '<div class="ss-item' + (n === 0 ? ' focus' : '') + (o.value === select.value ? ' selected' : '') + '" data-value="' + ERP.escape(o.value) + '">' + ERP.escape(o.text) + '</div>';
                n++;
            }
            list.innerHTML = html || '<div class="ss-empty">' + ERP.escape(T.noResults || 'No results') + '</div>';
            focus = 0;
            wrap.classList.add('open');
            // open upwards when there is no room under the box
            var rect = wrap.getBoundingClientRect();
            wrap.classList.toggle('up', window.innerHeight - rect.bottom < 280 && rect.top > 280);
            var chosen = $('.ss-item.selected', list);
            if (chosen && all) chosen.scrollIntoView({ block: 'nearest' });
        };
        var pick = function (value) {
            select.value = value;
            box.value = current();
            mark();
            close();
            select.dispatchEvent(new Event('change', { bubbles: true }));
        };
        box.value = current();
        mark();
        if (clear) clear.addEventListener('mousedown', function (e) { e.preventDefault(); pick(''); box.focus(); });
        box.addEventListener('focus', function () { box.select(); show(true); });
        // clicking a box that already has the cursor opens the list again, ready to type over
        box.addEventListener('click', function () { if (!wrap.classList.contains('open')) { box.select(); show(true); } });
        box.addEventListener('input', function () { show(false); });
        box.addEventListener('keydown', function (e) {
            var items = $$('.ss-item', list);
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!items.length) return;
                focus = (focus + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                items.forEach(function (it, n) { it.classList.toggle('focus', n === focus); });
                items[focus].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter' && wrap.classList.contains('open')) {
                e.preventDefault();
                if (items[focus]) pick(items[focus].getAttribute('data-value'));
            } else if (e.key === 'Escape') {
                close();
            }
        });
        // mousedown comes before blur, so the choice is not lost
        list.addEventListener('mousedown', function (e) {
            var item = e.target.closest('.ss-item');
            if (item) { e.preventDefault(); pick(item.getAttribute('data-value')); }
        });
        // the options or the value were changed from outside: show the chosen text again
        select._ssSync = function () { box.value = current(); mark(); };
        // a value set by another script (with a change event) shows in the box too
        select.addEventListener('change', function () { if (document.activeElement !== box) select._ssSync(); });
        box.addEventListener('blur', function () {
            if (box.value.trim() === '' && select.value !== '') pick('');
            else box.value = current();
            close();
        });
    };
    // Lists marked data-search, and every list long enough to need it (8 choices or more), become searchable.
    var enhance = function (scope) {
        $$('select', scope).forEach(function (select) {
            if (select.multiple || select.hasAttribute('data-plain') || select.closest('.input-group')) return;
            if (select.hasAttribute('data-search') || select.options.length >= 9) ERP.searchSelect(select);
        });
    };

    // ------------------------------------------------------- rates of the day
    // The rates pop-up opens by itself when today has no rate yet: once after signing in
    // (remembered for this browser tab), so closing it does not bring it back on every page.
    (function () {
        var again = $('.modal[data-open-now]');
        if (again) ERP.showModal(again);
        var modal = $('#ratesModal[data-auto-open]');
        if (!modal) return;
        var day = modal.getAttribute('data-auto-open');
        try {
            if (window.sessionStorage.getItem('erp-rates-asked') === day) return;
            window.sessionStorage.setItem('erp-rates-asked', day);
        } catch (err) { /* no storage: ask on this page */ }
        setTimeout(function () {
            ERP.showModal(modal);
            var first = $('input[inputmode="decimal"]', modal);
            if (first) { first.focus(); first.select(); }
        }, 250);
    })();

    // ------------------------------------------------------- attendance
    // Monthly sheet: when the absent days, the leave or the holidays change, the present days are
    // worked out again (days of the month minus the three). Holidays count as present, so the
    // total of a line is present + holidays. The present days can still be typed by hand.
    document.addEventListener('input', function (e) {
        if (!e.target.matches || !e.target.matches('input[data-days]')) return;
        var row = e.target.closest('[data-days-row]');
        if (!row) return;
        var box = function (kind) { return $('input[data-days="' + kind + '"]', row); };
        var number = function (kind) { var v = parseFloat(String(box(kind).value).replace(/,/g, '')); return isFinite(v) && v > 0 ? v : 0; };
        var tidy = function (value) { return String(Math.round(value * 10) / 10); };
        var month = parseFloat(row.getAttribute('data-days-month')) || 0;
        if (e.target.getAttribute('data-days') !== 'present') {
            box('present').value = tidy(Math.max(0, month - number('absent') - number('leave') - number('holidays')));
        }
        var out = $('[data-days-total]', row);
        if (out) {
            out.textContent = tidy(number('present') + number('holidays'));
            out.classList.toggle('text-danger', number('present') + number('absent') + number('leave') + number('holidays') > month);
        }
    });

    // ------------------------------------------------------- Excel and PDF
    // Every page that shows a table (a list or a report, not a form) gets two buttons in its title bar:
    // Excel downloads the table with the filters that are on the screen, PDF opens the page as a paper
    // with the print window, where "Save as PDF" makes the file.
    (function () {
        var main = $('.app-content');
        var header = main ? $('.page-header', main) : null;
        // a page that brings its own Excel and PDF buttons says so with data-no-export
        // nor one that this person may not print or export (permissions)
        if (!header || $('[data-no-export]', main) || document.body.hasAttribute('data-no-print')) return;
        var tables = $$('table.table', main).filter(function (table) {
            return !table.hasAttribute('data-rows') && !table.classList.contains('dash-table') && !table.closest('form[method="POST"], form[method="post"]') && $('tbody tr td', table);
        });
        if (!tables.length) return;
        var actions = $('.page-header-actions', header);
        if (!actions) {
            actions = document.createElement('div');
            actions.className = 'page-header-actions';
            header.appendChild(actions);
        }
        var link = function (params, icon, text, blank) {
            var url = new URL(window.location.href);
            Object.keys(params).forEach(function (key) { url.searchParams.set(key, params[key]); });
            var a = document.createElement('a');
            a.className = 'btn btn-outline-soft';
            a.href = url.toString();
            if (blank) { a.target = '_blank'; a.rel = 'noopener'; }
            a.innerHTML = ERP.icon(icon, 'me-1') + ' ' + ERP.escape(text);
            return a;
        };
        var group = document.createElement('span');
        group.className = 'export-buttons';
        group.appendChild(link({ export: 'xlsx' }, 's-file-excel', 'Excel', false));
        var pdf = link({ print: '1', pdf: '1' }, 's-file-pdf', 'PDF', false);
        pdf.setAttribute('data-pdf', '');
        group.appendChild(pdf);
        actions.insertBefore(group, actions.firstChild);
    })();

    // ------------------------------------------------------- permissions grid (roles and users)
    // Any action, or a "more" switch, needs View: ticking it ticks View; unticking View unticks the row.
    // Row, column, group and whole-grid boxes tick or untick many at once; the search hides rows that do not match.
    $$('[data-perm-matrix]').forEach(function (grid) {
        var boxes = function (scope) { return $$('input[name="permissions[]"]:not(:disabled)', scope); };
        var count = function () {
            var on = $('[data-perm-on]', grid);
            if (on) on.textContent = $$('input[name="permissions[]"]:checked', grid).length;
            $$('[data-perm-row]', grid).forEach(function (row) {
                var all = boxes(row);
                var head = $('[data-perm-row-all]', row);
                if (head) { head.checked = all.length > 0 && all.every(function (b) { return b.checked; }); head.indeterminate = !head.checked && all.some(function (b) { return b.checked; }); }
            });
            $$('[data-perm-group]', grid).forEach(function (group) {
                var all = boxes(group);
                var ticked = all.filter(function (b) { return b.checked; }).length;
                var head = $('[data-perm-group-all]', group);
                if (head) { head.checked = all.length > 0 && ticked === all.length; head.indeterminate = ticked > 0 && ticked < all.length; }
                var label = $('[data-perm-group-count]', group);
                if (label) label.textContent = ticked + ' / ' + all.length;
                $$('[data-perm-col]', group).forEach(function (col) {
                    var inCol = all.filter(function (b) { return b.getAttribute('data-perm') === col.getAttribute('data-perm-col'); });
                    col.checked = inCol.length > 0 && inCol.every(function (b) { return b.checked; });
                    col.indeterminate = !col.checked && inCol.some(function (b) { return b.checked; });
                });
            });
        };
        var follow = function (box) {
            var row = box.closest('[data-perm-row]');
            if (!row) return;
            var view = $('input[data-perm="view"]', row);
            if (box.checked && view && box !== view && !view.disabled) view.checked = true;
            // suppliers: turning on the screen shows both kinds until one is taken away
            var kinds = $$('input[data-perm="internal"], input[data-perm="external"]', row);
            if (box === view && box.checked && kinds.length && !kinds.some(function (b) { return b.checked; })) kinds.forEach(function (b) { b.checked = true; });
            if (!box.checked && box === view) boxes(row).forEach(function (b) { b.checked = false; });
        };
        grid.addEventListener('change', function (e) {
            var t = e.target;
            if (t.matches('input[name="permissions[]"]')) { follow(t); }
            else if (t.matches('[data-perm-row-all]')) { boxes(t.closest('[data-perm-row]')).forEach(function (b) { b.checked = t.checked; }); }
            else if (t.matches('[data-perm-group-all]')) { boxes(t.closest('[data-perm-group]')).forEach(function (b) { b.checked = t.checked; }); }
            else if (t.matches('[data-perm-col]')) {
                var group = t.closest('[data-perm-group]');
                boxes(group).filter(function (b) { return b.getAttribute('data-perm') === t.getAttribute('data-perm-col'); }).forEach(function (b) { b.checked = t.checked; follow(b); });
            } else if (t.matches('[data-perm-copy]') && t.value) {
                var list = JSON.parse(t.value);
                boxes(grid).forEach(function (b) { b.checked = list.indexOf(b.value) >= 0; });
                t.value = '';
            }
            count();
        });
        grid.addEventListener('click', function (e) {
            var all = e.target.closest('[data-perm-all]');
            if (!all) return;
            var on = all.getAttribute('data-perm-all') === '1';
            boxes(grid).forEach(function (b) { b.checked = on; });
            count();
        });
        var find = $('[data-perm-find]', grid);
        if (find) find.addEventListener('input', function () {
            var term = find.value.trim().toLowerCase();
            $$('[data-perm-group]', grid).forEach(function (group) {
                var any = false;
                $$('[data-perm-row]', group).forEach(function (row) {
                    var show = !term || row.getAttribute('data-perm-text').indexOf(term) >= 0;
                    row.classList.toggle('is-hidden', !show);
                    any = any || show;
                });
                group.classList.toggle('is-hidden', !any);
            });
        });
        count();
    });

    // ------------------------------------------------------- photos made smaller before upload
    //   <input type="file" data-shrink data-max-bytes="2031616" data-too-big="...">
    // A photo bigger than the limit (or wider than 2000 px) is redrawn as a JPEG that fits, so a phone photo of a
    // receipt (often 3 to 8 MB) is sent as about half a megabyte and stays sharp enough to read. Other files must fit.
    document.addEventListener('change', function (e) {
        var input = e.target;
        if (!input.matches || !input.matches('input[type="file"][data-shrink]') || !input.files || !input.files[0]) return;
        var file = input.files[0];
        var max = parseInt(input.getAttribute('data-max-bytes'), 10) || 2000000;
        var tooBig = function () { input.value = ''; window.alert(input.getAttribute('data-too-big') || 'The file is too big.'); };
        if (!/^image\/(jpeg|png|webp)$/i.test(file.type)) {
            if (file.size > max) tooBig();
            return;
        }
        var img = new Image();
        var src = URL.createObjectURL(file);
        img.onload = function () {
            URL.revokeObjectURL(src);
            var scale = Math.min(1, 2000 / Math.max(img.naturalWidth, img.naturalHeight));
            if (scale === 1 && file.size <= max) return;
            var canvas = document.createElement('canvas');
            canvas.width = Math.round(img.naturalWidth * scale);
            canvas.height = Math.round(img.naturalHeight * scale);
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            var tryQuality = function (quality) {
                canvas.toBlob(function (blob) {
                    if (!blob) return;
                    if (blob.size > max && quality > 0.45) { tryQuality(quality - 0.15); return; }
                    if (blob.size > max) { tooBig(); return; }
                    var smaller = new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
                    try {
                        var list = new DataTransfer();
                        list.items.add(smaller);
                        input.files = list.files;
                    } catch (err) {
                        if (file.size > max) tooBig();
                    }
                }, 'image/jpeg', quality);
            };
            tryQuality(0.85);
        };
        img.onerror = function () { URL.revokeObjectURL(src); if (file.size > max) tooBig(); };
        img.src = src;
    });

    // ------------------------------------------------------- PDF and Print without leaving the page
    //   <a href="/sales/5/print" data-pdf>    the paper is made in a hidden frame with ?pdf=1 and downloaded as a PDF file
    //   <a href="/sales/5/print" data-print>  the same paper goes straight to the print window
    // The link still works on its own (new tab, no JavaScript): it opens the paper.
    var paperFrame = function (url) {
        var frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        frame.style.cssText = 'position:fixed;left:-12000px;top:0;width:1000px;height:1400px;border:0;opacity:0;pointer-events:none';
        frame.src = url;
        document.body.appendChild(frame);
        return frame;
    };
    var busy = function (button, on) {
        button.classList.toggle('is-busy', on);
        if (on) { button.setAttribute('aria-disabled', 'true'); } else { button.removeAttribute('aria-disabled'); }
    };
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

    document.addEventListener('click', function (e) {
        var button = e.target.closest('a[data-pdf], a[data-print]');
        if (!button || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        e.preventDefault();
        if (button.getAttribute('aria-disabled') === 'true') return;
        var url = new URL(button.href, window.location.href);
        url.searchParams.set('print', '1');
        busy(button, true);

        // Print opens the print window. A phone cannot print a hidden frame: there the paper opens and prints itself.
        if (button.hasAttribute('data-print') && phone) {
            busy(button, false);
            url.searchParams.delete('pdf');
            url.searchParams.set('autoprint', '1');
            window.location.href = url.toString();
            return;
        }
        if (button.hasAttribute('data-print')) {
            url.searchParams.delete('pdf');
            var printFrame = paperFrame(url.toString());
            printFrame.addEventListener('load', function () {
                var w = printFrame.contentWindow;
                var done = function () { busy(button, false); setTimeout(function () { printFrame.remove(); }, 1000); };
                (w.document.fonts && w.document.fonts.ready ? w.document.fonts.ready : Promise.resolve()).then(function () {
                    setTimeout(function () {
                        w.addEventListener('afterprint', done);
                        w.focus();
                        w.print();
                        setTimeout(done, 60000);
                    }, 200);
                });
            });
            return;
        }

        // PDF: the paper opens first, with Download PDF and Print on top of it
        if (button.hasAttribute('data-pdf') && !button.hasAttribute('data-download')) {
            busy(button, false);
            url.searchParams.delete('pdf');
            window.location.href = url.toString();
            return;
        }

        url.searchParams.set('pdf', '1');
        var frame = paperFrame(url.toString());
        var finish = function () { window.removeEventListener('message', got); clearTimeout(timer); busy(button, false); setTimeout(function () { frame.remove(); }, 500); };
        var got = function (m) {
            if (m.origin !== window.location.origin || m.source !== frame.contentWindow || !m.data || !m.data.type) return;
            if (m.data.type === 'erp-pdf' && m.data.blob) {
                savePdf(m.data.blob, m.data.name || 'document.pdf', T.pdfStore).then(finish, finish);
            } else if (m.data.type === 'erp-pdf-failed') {
                finish();
                window.open(url.toString(), '_blank', 'noopener');
            }
        };
        // a slow connection gets two minutes; then the paper opens in a tab instead
        var timer = setTimeout(function () { finish(); window.open(url.toString(), '_blank', 'noopener'); }, 120000);
        window.addEventListener('message', got);
    });

    // ------------------------------------------------------- quick add
    // A pick list that can get a new record without leaving the page:
    //   <select data-quick-add="/suppliers/create" data-quick-title="New supplier">   a "+ New" link appears in its label
    //   <button data-quick-add="/items/raw/create" data-quick-target="select[data-item]">   for lists inside rows
    // The form opens in a pop-up, is saved in the background, and the new record is chosen in the list.
    var quickModal = null;
    var quickFor = null;
    var quickOpen = function (trigger) {
        var url = trigger.getAttribute('data-quick-add');
        if (!url || !window.fetch) return;
        quickFor = trigger;
        if (!quickModal) {
            quickModal = document.createElement('div');
            quickModal.className = 'modal fade erp-quick';
            quickModal.setAttribute('tabindex', '-1');
            quickModal.setAttribute('aria-hidden', 'true');
            quickModal.innerHTML = '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title"></h5>'
                + '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' + ERP.escape(T.cancel || 'Cancel') + '"></button></div><div class="modal-body"></div></div></div>';
            body.appendChild(quickModal);
        }
        var box = $('.modal-body', quickModal);
        $('.modal-title', quickModal).textContent = trigger.getAttribute('data-quick-title') || trigger.textContent.trim() || '';
        box.innerHTML = '<div class="text-center text-muted py-5">…</div>';
        ERP.showModal(quickModal);
        fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + 'modal=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) { if (!response.ok) throw new Error(String(response.status)); return response.text(); })
            .then(function (html) {
                box.innerHTML = html;
                // the pop-up must not reuse the ids of the page under it
                $$('[id]', box).forEach(function (el) { el.id = 'q-' + el.id; });
                $$('label[for]', box).forEach(function (el) { el.setAttribute('for', 'q-' + el.getAttribute('for')); });
                enhance(box);
                var form = $('form[data-quick-form]', box);
                if (form) form.addEventListener('submit', quickSend);
                var first = $('input:not([type="hidden"]):not([type="checkbox"]), select, textarea', box);
                if (first) first.focus();
            })
            .catch(function () { ERP.hideModal(quickModal); ERP.toast(T.failed || 'Could not open the form.', 'danger'); });
    };
    var quickSend = function (e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.currentTarget;
        if (form._busy) return;
        form._busy = true;
        var button = $('button[type="submit"]', form);
        if (button) button.classList.add('is-busy');
        var errors = $('[data-quick-errors]', form);
        var fail = function (messages) {
            form._busy = false;
            if (button) button.classList.remove('is-busy');
            if (!errors) return;
            errors.innerHTML = messages.map(function (m) { return '<div>' + ERP.escape(m) + '</div>'; }).join('');
            errors.hidden = false;
            errors.scrollIntoView({ block: 'nearest' });
        };
        fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) { return response.json().then(function (data) { return { ok: response.ok, data: data || {} }; }); })
            .then(function (result) {
                if (!result.ok) {
                    var list = [];
                    var bag = result.data.errors || {};
                    Object.keys(bag).forEach(function (key) { list = list.concat(bag[key]); });
                    fail(list.length ? list : [result.data.message || T.failed || 'Could not save.']);
                    return;
                }
                ERP.hideModal(quickModal);
                if (result.data.message) ERP.toast(result.data.message, 'success');
                quickRefresh(quickFor, (result.data.ids || []).concat(result.data.names || []).map(String));
            })
            .catch(function () { fail([T.failed || 'Could not save.']); });
    };
    // Read the page again in the background and copy the fresh choices into the lists, then pick the new record.
    var quickRefresh = function (trigger, ids) {
        var selector = trigger.getAttribute('data-quick-target');
        var targets = selector ? $$(selector) : [trigger];
        var templates = selector ? $$('template') : [];
        fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) { return response.text(); })
            .then(function (html) {
                var fresh = new DOMParser().parseFromString(html, 'text/html');
                var find = function (query) {
                    var found = fresh.querySelector(query);
                    for (var i = 0, all = fresh.querySelectorAll('template'); !found && i < all.length; i++) found = all[i].content.querySelector(query);
                    return found;
                };
                var copy = function (select, source) {
                    var keep = select.value;
                    select.innerHTML = source.innerHTML;
                    select.value = keep;
                    if (select.value !== keep) select.selectedIndex = 0;
                };
                var picked = false;
                targets.forEach(function (select) {
                    var source = (select.name && fresh.querySelector('select[name="' + select.name.replace(/"/g, '\\"') + '"]')) || (selector ? find(selector) : null);
                    if (!source) return;
                    copy(select, source);
                    // the new record goes into the list that asked for it, or into the first empty row
                    if (!picked && (!selector || !select.value)) {
                        for (var i = 0; i < ids.length; i++) {
                            select.value = ids[i];
                            if (select.value === ids[i]) { picked = true; break; }
                        }
                        if (!picked) select.value = '';
                    }
                    if (select._ssSync) select._ssSync();
                    if (select.value) select.dispatchEvent(new Event('change', { bubbles: true }));
                });
                templates.forEach(function (template) {
                    var inside = template.content.querySelector(selector);
                    var source = inside ? find(selector) : null;
                    if (source) inside.innerHTML = source.innerHTML;
                });
            })
            .catch(function () { return null; });
    };
    // a small "+ New" link in the label of every pick list that allows it
    $$('select[data-quick-add]').forEach(function (select) {
        if (select.closest('.modal')) return;
        var label = select.id ? $('label[for="' + select.id + '"]') : null;
        if (!label) return;
        var link = document.createElement('button');
        link.type = 'button';
        link.className = 'quick-add';
        link.innerHTML = ERP.icon('s-plus') + ' ' + ERP.escape(T.addNew || 'New');
        link.title = select.getAttribute('data-quick-title') || '';
        link.addEventListener('click', function () { quickOpen(select); });
        label.classList.add('has-quick-add');
        label.appendChild(link);
    });
    document.addEventListener('click', function (e) {
        var button = e.target.closest('button[data-quick-add]');
        if (button) { e.preventDefault(); quickOpen(button); }
    });

    // ------------------------------------------------------- rows of a paper
    // <table data-rows> with <tbody data-rows-body>, <template data-row-template> (uses __i__ as
    // the row number), a [data-add-row] button and a [data-remove-row] button in every row.
    var rowCounter = 1000;
    document.addEventListener('click', function (e) {
        var add = e.target.closest('[data-add-row]');
        if (add) {
            // a form can have several groups of rows: data-add-row="costs" works on data-rows-body="costs"
            var form = add.closest('form');
            var group = add.getAttribute('data-add-row');
            var pick = group ? '="' + group + '"' : '';
            var body = $('[data-rows-body' + pick + ']', form);
            var template = $('[data-row-template' + pick + ']', form);
            if (!body || !template) return;
            var holder = document.createElement('template');
            holder.innerHTML = template.innerHTML.replace(/__i__/g, String(rowCounter++));
            var row = holder.content.firstElementChild;
            body.appendChild(row);
            enhance(row);
            var first = $('input:not([type="hidden"]), select', row);
            if (first) first.focus();
            return;
        }
        var remove = e.target.closest('[data-remove-row]');
        if (remove) {
            var tr = remove.closest('[data-row]');
            var tbody = tr.parentNode;
            if ($$('[data-row]', tbody).length > 1) tr.remove();
            else $$('input:not([type="hidden"])', tr).forEach(function (i) { i.value = ''; });
            recalc(tbody.closest('form'));
        }
    });

    // Totals of a sale or purchase. Only for showing: the server calculates again when saving.
    var num = function (v) { var n = parseFloat(String(v == null ? '' : v).replace(/,/g, '')); return isFinite(n) ? n : 0; };
    var show2 = function (n) { return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    function recalc(form) {
        if (!form || !form.hasAttribute('data-totals')) return;
        var subtotal = 0;
        $$('[data-row]', form).forEach(function (row) {
            var qty = $('input[data-qty]', row);
            var price = $('input[data-price]', row);
            var out = $('[data-line-total]', row);
            if (!qty || !price) return;
            var total = Math.round(num(qty.value) * num(price.value) * 100) / 100;
            subtotal += total;
            if (out) out.textContent = show2(total);
        });
        var discount = num(($('input[data-discount]', form) || {}).value);
        var set = function (sel, value) { var el = $(sel, form); if (el) el.textContent = show2(value); };
        set('[data-subtotal]', subtotal);
        set('[data-grand]', subtotal - discount);
        var paid = num(($('input[data-paid]', form) || {}).value);
        set('[data-remaining]', subtotal - discount - paid);
        // the bill's last lines: received, old balance (the customer's balance before this bill) and grand total
        var party = $('select[data-party]', form);
        var chosen = party && party.value ? party.options[party.selectedIndex] : null;
        var old = chosen ? num(chosen.getAttribute('data-balance')) : 0;
        set('[data-bill-paid]', paid);
        set('[data-bill-old]', old);
        set('[data-bill-grand]', subtotal - discount - paid + old);
    }
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('select[data-party]')) recalc(e.target.closest('form'));
    });
    document.addEventListener('input', function (e) { recalc(e.target.closest('form')); });
    // choosing an item fills its usual price and unit
    document.addEventListener('change', function (e) {
        var select = e.target;
        if (!select.matches || !select.matches('select[data-item]')) return;
        var option = select.options[select.selectedIndex];
        var row = select.closest('[data-row]');
        if (!option || !row) return;
        var price = $('input[data-price]', row);
        var form = select.closest('form');
        var party = $('select[data-party]', form);
        var partyOption = party ? party.options[party.selectedIndex] : null;
        var inBase = !party || (partyOption && partyOption.getAttribute('data-cur') === form.getAttribute('data-base'));
        // a customer's own price (Customer Price Lists) comes first, then the usual price
        var own = null;
        try { own = ((JSON.parse(form.getAttribute('data-prices') || '{}')[party ? party.value : ''] || {})[select.value]) || null; } catch (err) { own = null; }
        if (price && !price.value && own) price.value = own;
        if (price && !price.value && inBase && option.getAttribute('data-price')) price.value = option.getAttribute('data-price');
        // the unit label of the row, never the product options (they carry data-unit too: picking the first
        // product used to write its unit over that product's name)
        var unit = $(':not(option)[data-unit]', row);
        if (unit) unit.textContent = option.getAttribute('data-unit') || (unit.closest('.input-group') ? '\u2014' : '');
        recalc(select.closest('form'));
    });
    // the currency of the chosen customer or supplier is shown next to the totals
    var showCurrency = function (form) {
        var party = $('select[data-party]', form);
        var option = party ? party.options[party.selectedIndex] : null;
        var code = option && option.value ? option.getAttribute('data-cur') : '';
        $$('[data-party-cur]', form).forEach(function (el) { el.textContent = code; });
    };
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('select[data-party]')) showCurrency(e.target.closest('form'));
    });
    // choosing the paper's currency keeps only the customers or suppliers with an account in it
    var pickCurrency = function (pick) {
        var form = pick.closest('form');
        var party = $('select[data-party]', form);
        var chosen = pick.options[pick.selectedIndex];
        var code = chosen && chosen.value ? chosen.getAttribute('data-code') : '';
        if (party) {
            Array.prototype.forEach.call(party.options, function (o) { if (o.value) o.hidden = !!code && o.getAttribute('data-cur') !== code; });
            var now = party.options[party.selectedIndex];
            if (now && now.hidden) { party.value = ''; party.dispatchEvent(new Event('change', { bubbles: true })); }
            if (party._ssSync) party._ssSync();
        }
        if (!party || !party.value) $$('[data-party-cur]', form).forEach(function (el) { el.textContent = code; });
    };
    document.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('select[data-currency-pick]')) pickCurrency(e.target);
        // a customer or supplier chosen first sets the currency to theirs
        if (e.target.matches && e.target.matches('select[data-party]')) {
            var pick = $('select[data-currency-pick]', e.target.closest('form'));
            var o = e.target.options[e.target.selectedIndex];
            if (pick && o && o.value) {
                var match = Array.prototype.filter.call(pick.options, function (c) { return c.getAttribute('data-code') === o.getAttribute('data-cur'); })[0];
                if (match && pick.value !== match.value) { pick.value = match.value; if (pick._ssSync) pick._ssSync(); }
            }
        }
    });
    $$('select[data-currency-pick]').forEach(function (pick) { if (pick.value) pickCurrency(pick); });
    $$('form[data-totals]').forEach(function (form) { recalc(form); showCurrency(form); });

    // Currency exchange form: the currencies follow the chosen account, the rate comes from the
    // rates table (or is typed by hand), and the buying amount is worked out while typing.
    $$('form[data-exchange]').forEach(function (form) {
        var rates = {};
        try { rates = JSON.parse(form.getAttribute('data-rates') || '{}') || {}; } catch (err) { rates = {}; }
        var holder = $('[name="holder"]', form);
        var sellCur = $('[data-exchange-sell]', form);
        var buyCur = $('[data-exchange-buy]', form);
        var sellAmount = $('[name="sell_amount"]', form);
        var buyAmount = $('[name="buy_amount"]', form);
        var rate = $('[name="rate"]', form);
        var operation = $('[name="operation"]', form);
        var date = $('[name="date"]', form);
        var hint = $('[data-rate-hint]', form);
        var sum = $('[data-exchange-sum]', form);
        if (!holder || !sellCur || !buyCur) return;

        var number = function (input) { var v = parseFloat(String(input.value).replace(/,/g, '')); return isFinite(v) && v > 0 ? v : 0; };
        var show = function (value, decimals) {
            if (!(value > 0) || !isFinite(value)) return '';
            var text = value.toFixed(decimals);
            if (decimals > 2) text = text.replace(/0+$/, '').replace(/\.$/, '');
            return ERP.formatNumber(text);
        };
        var code = function (select) { var o = select.options[select.selectedIndex]; return o ? o.getAttribute('data-code') : ''; };
        var say = function (key) { if (hint) hint.textContent = key ? form.getAttribute('data-text-' + key) || '' : ''; };

        var summary = function () {
            $$('[data-sell-code]', form).forEach(function (el) { el.textContent = '(' + code(sellCur) + ')'; });
            $$('[data-buy-code]', form).forEach(function (el) { el.textContent = '(' + code(buyCur) + ')'; });
            if (!sum) return;
            var sold = number(sellAmount), bought = number(buyAmount), r = number(rate);
            sum.hidden = !(sold && bought && r);
            if (!sum.hidden) {
                sum.textContent = show(sold, 2) + ' ' + code(sellCur) + ' ' + (operation.value === 'divide' ? '÷' : '×') + ' ' + show(r, 6) + ' = ' + show(bought, 2) + ' ' + code(buyCur);
            }
        };
        var calcBuy = function () {
            var sold = number(sellAmount), r = number(rate);
            buyAmount.value = sold && r ? show(operation.value === 'divide' ? sold / r : sold * r, 2) : '';
            summary();
        };
        var calcRate = function () {
            var sold = number(sellAmount), bought = number(buyAmount);
            if (sold && bought) { rate.value = show(operation.value === 'divide' ? sold / bought : bought / sold, 6); say('manual'); }
            summary();
        };
        var tableRate = function () {
            if (!holder.value) { say(''); summary(); return; }
            var s = parseFloat(rates[sellCur.value]), b = parseFloat(rates[buyCur.value]);
            if (!(s > 0) || !(b > 0)) { rate.value = ''; say('none'); calcBuy(); return; }
            operation.value = b >= s ? 'multiply' : 'divide';
            rate.value = show(b >= s ? b / s : s / b, 6);
            say('table');
            calcBuy();
        };
        // only the currencies the chosen account has can be picked, and never the same one twice
        var limit = function () {
            var option = holder.options[holder.selectedIndex];
            var allowed = option && option.value ? String(option.getAttribute('data-currencies') || '').split(',') : null;
            [sellCur, buyCur].forEach(function (select) {
                Array.prototype.forEach.call(select.options, function (o) {
                    var ok = !allowed || allowed.indexOf(o.value) >= 0;
                    o.hidden = !ok;
                    o.disabled = !ok;
                });
                if (select.options[select.selectedIndex] && select.options[select.selectedIndex].disabled) {
                    var first = Array.prototype.filter.call(select.options, function (o) { return !o.disabled; })[0];
                    if (first) select.value = first.value;
                }
            });
        };
        var differ = function (changed) {
            if (sellCur.value !== buyCur.value) return;
            var other = changed === buyCur ? sellCur : buyCur;
            var next = Array.prototype.filter.call(other.options, function (o) { return !o.disabled && o.value !== changed.value; })[0];
            if (next) other.value = next.value;
        };

        holder.addEventListener('change', function () { limit(); differ(sellCur); tableRate(); });
        sellCur.addEventListener('change', function () { differ(sellCur); tableRate(); });
        buyCur.addEventListener('change', function () { differ(buyCur); tableRate(); });
        sellAmount.addEventListener('input', calcBuy);
        rate.addEventListener('input', function () { say('manual'); calcBuy(); });
        operation.addEventListener('change', calcBuy);
        buyAmount.addEventListener('input', calcRate);
        var again = $('[data-table-rate]', form);
        if (again) again.addEventListener('click', tableRate);
        if (date) date.addEventListener('change', function () {
            var url = form.getAttribute('data-rates-url');
            if (!url || !date.value || !window.fetch) return;
            var query = '?date=' + encodeURIComponent(date.value) + ($('input[name="_shamsi[]"]', form) ? '&_shamsi[]=date' : '');
            fetch(url + query, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (response) { return response.ok ? response.json() : null; })
                .then(function (data) { if (data) { rates = data; tableRate(); } })
                .catch(function () { return null; });
        });

        limit();
        differ(sellCur);
        if (rate.value) summary(); else tableRate();
    });

    // Money in / money out with several lines: each line is a cash box, bank or sarafi in its own currency.
    // The amount is turned into the currency of the person's account with the rate of the day
    // (or a rate typed on the line); the amount in the person's currency can also be typed by hand.
    $$('form[data-money-lines]').forEach(function (form) {
        var rates = {};
        try { rates = JSON.parse(form.getAttribute('data-rates') || '{}') || {}; } catch (err) { rates = {}; }
        var kind = form.getAttribute('data-kind');
        var texts = {};
        try { texts = JSON.parse(form.getAttribute('data-texts') || '{}') || {}; } catch (err) { texts = {}; }
        var t = function (key) { return texts[key] || key; };
        var other = $('select[name="other_id"]', form);
        var num = function (input) { var v = parseFloat(String(input ? input.value : '').replace(/,/g, '')); return isFinite(v) && v > 0 ? v : 0; };
        var show = function (v, d) { if (!(v > 0) || !isFinite(v)) return ''; var t = v.toFixed(d); if (d > 2) t = t.replace(/0+$/, '').replace(/\.$/, ''); return ERP.formatNumber(t); };
        var money2 = function (v) { var neg = v < 0; return (neg ? '-' : '') + ERP.formatNumber(Math.abs(v).toFixed(2)); };
        var picked = function (select) { var o = select && select.options[select.selectedIndex]; return o && o.value ? o : null; };
        var rows = function () { return $$('.money-line[data-row]', form); };
        var setText = function (sel, text, scope) { $$(sel, scope || form).forEach(function (el) { el.textContent = text; }); };
        // how a balance reads for this account: "owes us" / "we owe", and its colour
        var describe = function (o, v) {
            if (Math.abs(v) < 0.005) return { words: '', tone: 'is-zero' };
            var pos = v > 0;
            return { words: o.getAttribute(pos ? 'data-pos' : 'data-neg') || '', tone: o.getAttribute(pos ? 'data-pos-tone' : 'data-neg-tone') || '' };
        };
        var line = function (row, from) {
            var money = picked($('select[data-money]', row));
            var person = picked(other);
            var amount = $('[data-line-amount]', row), rate = $('[data-line-rate]', row), op = $('[data-line-op]', row), out = $('[data-line-other]', row);
            var mCur = money ? money.getAttribute('data-cur') : '', pCur = person ? person.getAttribute('data-cur') : '';
            $('[data-line-cur]', row).textContent = mCur || '—';
            // what is in the cash box now; money out cannot take more than that
            var avail = $('[data-line-available]', row);
            if (money) {
                var bal = parseFloat(money.getAttribute('data-balance') || '0');
                var short = kind === 'out' && num(amount) > bal + 0.004;
                avail.textContent = (short ? t('Only') + ' ' : t('Balance') + ': ') + money2(bal) + ' ' + mCur;
                avail.classList.toggle('is-short', short);
            } else { avail.textContent = ''; avail.classList.remove('is-short'); }
            var same = !money || !person || money.getAttribute('data-cur-id') === person.getAttribute('data-cur-id');
            $('[data-line-rate-box]', row).hidden = same;
            $('[data-line-same]', row).hidden = !same || !money || !person;
            var hint = $('[data-line-rate-hint]', row);
            if (from === 'other') { row.setAttribute('data-other-manual', ''); hint.textContent = ''; return; }
            if (from === 'rate') row.setAttribute('data-rate-manual', '');
            if (same) { out.value = show(num(amount), 2); out.readOnly = !!money && !!person; hint.textContent = ''; return; }
            out.readOnly = false;
            if (!row.hasAttribute('data-rate-manual') || !rate.value) {
                var m = parseFloat(rates[money.getAttribute('data-cur-id')]), p = parseFloat(rates[person.getAttribute('data-cur-id')]);
                if (m > 0 && p > 0) { op.value = p >= m ? 'multiply' : 'divide'; rate.value = show(p >= m ? p / m : m / p, 6); }
            }
            var r = num(rate);
            hint.textContent = r ? (op.value === 'divide' ? '1 ' + pCur + ' = ' + show(r, 6) + ' ' + mCur : '1 ' + mCur + ' = ' + show(r, 6) + ' ' + pCur) : '';
            if (row.hasAttribute('data-other-manual') && from !== 'rate' && from !== 'amount') return;
            row.removeAttribute('data-other-manual');
            var a = num(amount);
            out.value = a && r ? show(op.value === 'divide' ? a / r : a * r, 2) : '';
        };
        var total = function () {
            var sum = 0, list = [];
            var person = picked(other);
            var pCur = person ? person.getAttribute('data-cur') : '';
            rows().forEach(function (row) {
                var v = num($('[data-line-other]', row));
                sum += v;
                var money = picked($('select[data-money]', row)), a = num($('[data-line-amount]', row));
                if (money && a) list.push([show(a, 2) + ' ' + money.getAttribute('data-cur'), v ? show(v, 2) + ' ' + pCur : '', money.getAttribute('data-cur') !== pCur]);
            });
            var totalEl = $('[data-lines-total]', form);
            if (totalEl) totalEl.textContent = ERP.formatNumber(sum.toFixed(2));
            setText('[data-person-cur]', pCur || '—');
            setText('[data-person-cur-head]', pCur ? '(' + pCur + ')' : '');
            // the person's account before and after this entry
            var card = $('[data-person-card]', form);
            if (card) card.hidden = !person;
            setText('[data-sum-person]', person ? person.textContent.split(' · ')[0] : t('Choose who first'));
            if (!person) { ['[data-sum-now]', '[data-sum-this]', '[data-sum-after]', '[data-sum-words]'].forEach(function (s) { setText(s, s === '[data-sum-words]' ? '' : '—'); }); }
            else {
                var now = parseFloat(person.getAttribute('data-balance') || '0');
                var after = kind === 'in' ? now - sum : now + sum;
                var dn = describe(person, now), da = describe(person, after);
                setText('[data-person-cur-badge]', pCur);
                var nowEl = $('[data-person-now]', form);
                if (nowEl) { nowEl.textContent = t('Balance now') + ': ' + ERP.formatNumber(Math.abs(now).toFixed(2)) + ' ' + pCur + (dn.words ? ' · ' + dn.words : ''); nowEl.className = 'me-person-bal ' + dn.tone; }
                var sumNow = $('[data-sum-now]', form), sumAfter = $('[data-sum-after]', form);
                sumNow.textContent = ERP.formatNumber(Math.abs(now).toFixed(2)) + ' ' + pCur; sumNow.className = dn.tone;
                setText('[data-sum-this]', (kind === 'in' ? '− ' : '+ ') + ERP.formatNumber(sum.toFixed(2)) + ' ' + pCur);
                sumAfter.textContent = ERP.formatNumber(Math.abs(after).toFixed(2)) + ' ' + pCur; sumAfter.className = da.tone;
                var words = $('[data-sum-words]', form);
                words.textContent = Math.abs(after) < 0.005 ? t('Settled: nothing left between you.') : (da.words ? da.words.charAt(0).toUpperCase() + da.words.slice(1) + ' ' + ERP.formatNumber(Math.abs(after).toFixed(2)) + ' ' + pCur : '');
                words.className = 'ms-words ' + da.tone;
            }
            var ul = $('[data-sum-lines]', form);
            if (ul) {
                ul.innerHTML = '';
                list.forEach(function (it) {
                    var li = document.createElement('li');
                    var a = document.createElement('span'); a.textContent = it[0]; li.appendChild(a);
                    if (it[2] && it[1]) { var b = document.createElement('span'); b.className = 'ms-conv'; b.textContent = '→ ' + it[1]; li.appendChild(b); }
                    ul.appendChild(li);
                });
            }
        };
        var all = function (from) { rows().forEach(function (row) { line(row, from); }); total(); };
        // choosing the person fills the first empty line with the cash box of the same currency
        var pickCash = function () {
            var person = picked(other);
            var first = $('.money-line[data-row] select[data-money]', form);
            if (!person || !first || first.value) return;
            var match = null;
            Array.prototype.forEach.call(first.options, function (o) {
                if (!o.value || o.getAttribute('data-cur-id') !== person.getAttribute('data-cur-id')) return;
                if (!match || (o.hasAttribute('data-cash') && !match.hasAttribute('data-cash'))) match = o;
            });
            if (match) { first.value = match.value; if (first._ssSync) first._ssSync(); }
        };
        form.addEventListener('input', function (e) {
            var row = e.target.closest('.money-line[data-row]');
            if (!row) return;
            line(row, e.target.hasAttribute('data-line-other') ? 'other' : (e.target.hasAttribute('data-line-rate') ? 'rate' : 'amount'));
            total();
        });
        form.addEventListener('change', function (e) {
            if (e.target === other) { pickCash(); all('person'); return; }
            var row = e.target.closest('.money-line[data-row]');
            if (!row) return;
            if (e.target.hasAttribute('data-money')) row.removeAttribute('data-rate-manual');
            line(row, e.target.hasAttribute('data-line-op') ? 'rate' : 'money');
            total();
        });
        form.addEventListener('click', function (e) {
            if (e.target.closest('[data-add-row], [data-remove-row]')) setTimeout(function () { all('row'); }, 0);
        });
        pickCash();
        all('start');
    });

    // Money form: show the second amount only when the two accounts use different currencies.
    $$('form[data-money-form]').forEach(function (form) {
        var sync = function () {
            var cur = {};
            $$('select[data-currency-of]', form).forEach(function (s) {
                var o = s.options[s.selectedIndex];
                cur[s.getAttribute('data-currency-of')] = o && o.value ? o.getAttribute('data-cur') : '';
            });
            $$('[data-cur-label]', form).forEach(function (el) { var c = cur[el.getAttribute('data-cur-label')]; el.textContent = c ? '(' + c + ')' : ''; });
            var box = $('[data-other-amount]', form);
            if (box) {
                var differ = !!cur.money && !!cur.other && cur.money !== cur.other;
                box.hidden = !differ;
                if (!differ) $('input', box).value = '';
            }
        };
        // Money in / money out: choosing the person picks the cash box of the same currency.
        // A money account the user already chose in that currency is left alone.
        var pickMoney = function () {
            var other = $('select[data-currency-of="other"]', form);
            var money = $('select[data-currency-of="money"]', form);
            if (!other || !money) return;
            var chosen = other.options[other.selectedIndex];
            var cur = chosen && chosen.value ? chosen.getAttribute('data-cur') : '';
            var now = money.options[money.selectedIndex];
            if (!cur || (now && now.value && now.getAttribute('data-cur') === cur)) return;
            var match = null;
            for (var i = 0; i < money.options.length; i++) {
                var o = money.options[i];
                if (!o.value || o.getAttribute('data-cur') !== cur) continue;
                // a cash box comes before a bank or sarafi
                if (o.hasAttribute('data-cash')) { match = o; break; }
                match = match || o;
            }
            if (match) { money.value = match.value; if (money._ssSync) money._ssSync(); }
        };
        form.addEventListener('change', function (e) {
            if (form.hasAttribute('data-auto-money') && e.target.matches && e.target.matches('select[data-currency-of="other"]')) pickMoney();
            sync();
        });
        if (form.hasAttribute('data-auto-money')) pickMoney();
        sync();
    });

    // ------------------------------------------- tables become cards on phones
    var SKIP = '.keep-table, .table-sm';
    ERP.cardify = function (table) {
        if (table.matches(SKIP)) return;
        if (!phone()) { table.classList.remove('table-cards'); return; }
        var heads = $$('thead tr:first-child th', table).map(function (th) { return th.textContent.trim(); });
        $$('tbody > tr', table).forEach(function (tr) {
            var cells = Array.prototype.slice.call(tr.children);
            cells.forEach(function (td, i) {
                if (td.tagName !== 'TD') return;
                td.setAttribute('data-label', heads[i] || '');
                td.classList.toggle('cell-primary', i === 0);
                td.classList.toggle('cell-actions', i === cells.length - 1 && !!$('.btn, .btn-act, .dropdown', td));
            });
        });
        table.classList.add('table-cards');
    };
    var cardifyAll = function () { $$('.app-content table.table').forEach(ERP.cardify); };
    var resizeTimer;
    window.addEventListener('resize', function () { clearTimeout(resizeTimer); resizeTimer = setTimeout(cardifyAll, 200); });

    // -------------------------------------------------------------------- boot
    if (!$('.app-content h1')) body.classList.add('no-large-title');
    var onScroll = function () { body.classList.toggle('is-scrolled', window.scrollY > 28); };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
    syncTheme();
    $$(AMOUNT).forEach(function (input) { if (input.value) input.value = ERP.formatNumber(input.value); });
    enhance(document);
    cardifyAll();
    var active = $('#sidebarMenu .menu-sublink.active, #sidebarMenu .menu-item.active > .menu-link');
    var scroller = $('#sidebarScroll');
    if (active && scroller) scroller.scrollTop = Math.max(0, active.getBoundingClientRect().top - scroller.clientHeight / 2);
    body.classList.add('is-ready', 'app-ready');
})();
