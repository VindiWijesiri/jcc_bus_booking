/* =====================================================================
 * JCC.LK - System-Wide Popup Alert & Flash Overlay Controller
 * Automatically turns every flash message, inline .alert-success /
 * .alert-danger notice, and JS window.alert() call into a sleek popup.
 * ===================================================================== */
(function () {
    'use strict';

    var META = {
        success: { title: 'Success!', icon: 'fa-solid fa-circle-check', btn: 'Done', autoMs: 5500 },
        danger:  { title: 'Error', icon: 'fa-solid fa-circle-exclamation', btn: 'Close', autoMs: 0 },
        warning: { title: 'Notice', icon: 'fa-solid fa-triangle-exclamation', btn: 'Got It', autoMs: 0 },
        info:    { title: 'Information', icon: 'fa-solid fa-circle-info', btn: 'OK', autoMs: 5500 }
    };

    var queue = [];
    var isOpen = false;
    var timer = null;
    var remaining = 0;
    var startedAt = 0;
    var currentAutoMs = 0;
    var els = null;

    function normType(t) {
        t = String(t || 'info').toLowerCase();
        if (t === 'error') return 'danger';
        return META[t] ? t : 'info';
    }

    function guessTypeFromText(msg) {
        var s = String(msg || '').toLowerCase();
        if (/(error|fail|invalid|denied|cannot|could not|required|must |expired|unable|please select|please enter|please fill|maximum |different)/.test(s)) {
            return 'danger';
        }
        if (/(success|saved|updated|created|deleted|sent|completed|approved|confirmed|verified|paid)/.test(s)) {
            return 'success';
        }
        return 'info';
    }

    function ensureDom() {
        if (els) return els;
        var backdrop = document.createElement('div');
        backdrop.className = 'jcc-popup-backdrop no-print';
        backdrop.setAttribute('role', 'dialog');
        backdrop.setAttribute('aria-modal', 'true');
        backdrop.setAttribute('aria-live', 'assertive');
        backdrop.innerHTML =
            '<div class="jcc-popup-card" tabindex="-1">' +
                '<button type="button" class="jcc-popup-close" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>' +
                '<div class="jcc-popup-icon"><i class="fa-solid fa-circle-info"></i></div>' +
                '<div class="jcc-popup-count d-none"></div>' +
                '<h3 class="jcc-popup-title"></h3>' +
                '<p class="jcc-popup-msg"></p>' +
                '<button type="button" class="jcc-popup-btn">OK</button>' +
                '<div class="jcc-popup-progress"></div>' +
            '</div>';
        document.body.appendChild(backdrop);

        els = {
            backdrop: backdrop,
            card: backdrop.querySelector('.jcc-popup-card'),
            close: backdrop.querySelector('.jcc-popup-close'),
            iconWrap: backdrop.querySelector('.jcc-popup-icon'),
            icon: backdrop.querySelector('.jcc-popup-icon i'),
            count: backdrop.querySelector('.jcc-popup-count'),
            title: backdrop.querySelector('.jcc-popup-title'),
            msg: backdrop.querySelector('.jcc-popup-msg'),
            btn: backdrop.querySelector('.jcc-popup-btn'),
            bar: backdrop.querySelector('.jcc-popup-progress')
        };

        function onDismiss() { closeCurrent(); }
        els.close.addEventListener('click', onDismiss);
        els.btn.addEventListener('click', onDismiss);
        backdrop.addEventListener('click', function (e) {
            if (e.target === backdrop) onDismiss();
        });
        els.card.addEventListener('mouseenter', function () {
            if (timer && currentAutoMs > 0) {
                clearTimeout(timer);
                timer = null;
                remaining = Math.max(400, remaining - (Date.now() - startedAt));
            }
        });
        els.card.addEventListener('mouseleave', function () {
            if (isOpen && currentAutoMs > 0 && !timer && remaining > 0) {
                startedAt = Date.now();
                timer = setTimeout(closeCurrent, remaining);
            }
        });
        document.addEventListener('keydown', function (e) {
            if (!isOpen) return;
            if (e.key === 'Escape') {
                e.preventDefault();
                closeCurrent();
            }
        });

        return els;
    }

    function showNext() {
        if (!queue.length) {
            isOpen = false;
            return;
        }
        var d = ensureDom();
        var item = queue.shift();
        var t = normType(item.type);
        var m = META[t];

        clearTimeout(timer);
        timer = null;
        isOpen = true;

        d.card.className = 'jcc-popup-card is-' + t;
        d.icon.className = m.icon;
        d.title.textContent = item.title || m.title;
        d.msg.textContent = item.message || '';
        d.btn.textContent = item.btnText || (queue.length ? 'Next' : m.btn);

        if (queue.length > 0) {
            d.count.textContent = (queue.length + 1) + ' messages';
            d.count.classList.remove('d-none');
        } else {
            d.count.classList.add('d-none');
        }

        // Restart icon pop animation
        d.iconWrap.style.animation = 'none';
        void d.iconWrap.offsetWidth;
        d.iconWrap.style.animation = '';

        // Progress bar reset
        d.bar.classList.remove('is-running');
        currentAutoMs = (queue.length > 0) ? 0 : (typeof item.autoMs === 'number' ? item.autoMs : m.autoMs);
        if (currentAutoMs > 0) {
            d.bar.style.setProperty('--popup-ms', currentAutoMs + 'ms');
            void d.bar.offsetWidth;
            d.bar.classList.add('is-running');
            remaining = currentAutoMs;
            startedAt = Date.now();
            timer = setTimeout(closeCurrent, remaining);
        }

        d.backdrop.classList.add('is-open');
        setTimeout(function () {
            try { d.btn.focus({ preventScroll: true }); } catch (e) {}
        }, 60);
    }

    function closeCurrent() {
        clearTimeout(timer);
        timer = null;
        remaining = 0;
        if (!els) return;
        els.bar.classList.remove('is-running');
        els.backdrop.classList.remove('is-open');
        if (queue.length > 0) {
            setTimeout(showNext, 160);
        } else {
            isOpen = false;
        }
    }

    function enqueue(type, message, title, opts) {
        var text = String(message || '').trim();
        if (!text) return;
        var entry = { type: normType(type), message: text, title: title || null };
        if (opts && typeof opts.autoMs === 'number') entry.autoMs = opts.autoMs;
        if (opts && opts.btnText) entry.btnText = opts.btnText;
        queue.push(entry);
        if (!isOpen) {
            if (document.body) {
                showNext();
            } else {
                document.addEventListener('DOMContentLoaded', showNext, { once: true });
            }
        }
    }

    function scanPageMessages() {
        // 1. Structured flash payloads from render_flashes()
        document.querySelectorAll('[data-jcc-popup]').forEach(function (el) {
            if (el.dataset.jccPopupDone === '1') return;
            el.dataset.jccPopupDone = '1';
            var type = el.dataset.popupType || 'info';
            var msg = (el.dataset.popupMsg || el.textContent || '').trim();
            if (msg) enqueue(type, msg);
            el.remove();
        });

        // 2. Inline Bootstrap success / danger feedback alerts (ignore static banners or data-no-popup)
        document.querySelectorAll('.alert.alert-success, .alert.alert-danger').forEach(function (el) {
            if (el.hasAttribute('data-no-popup')) return;
            if (el.closest('[data-no-popup], .modal, #contactSuccessOverlay')) return;
            if (el.dataset.jccPopupDone === '1') return;
            var clone = el.cloneNode(true);
            clone.querySelectorAll('.btn-close, button').forEach(function (b) { b.remove(); });
            var msg = (clone.innerText || clone.textContent || '').replace(/\s+/g, ' ').trim();
            if (!msg) return;
            el.dataset.jccPopupDone = '1';
            var type = el.classList.contains('alert-danger') ? 'danger' : 'success';
            enqueue(type, msg);
            el.remove();
        });
    }

    // Override native browser alert() with sleek JCC Popup
    var nativeAlert = window.alert ? window.alert.bind(window) : null;
    window.alert = function (message) {
        try {
            if (!document.body) {
                if (nativeAlert) nativeAlert(message);
                return;
            }
            enqueue(guessTypeFromText(message), String(message ?? ''));
        } catch (e) {
            if (nativeAlert) nativeAlert(message);
        }
    };

    window.JCCPopup = {
        show: enqueue,
        success: function (msg, title) { enqueue('success', msg, title); },
        error: function (msg, title) { enqueue('danger', msg, title); },
        warning: function (msg, title) { enqueue('warning', msg, title); },
        info: function (msg, title) { enqueue('info', msg, title); },
        close: closeCurrent,
        scan: scanPageMessages
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', scanPageMessages);
    } else {
        scanPageMessages();
    }
})();
