/* =====================================================================
 * JCC.LK - Global Search & Filter Scroll-Position Preservation
 * Keeps the user at the exact same scroll position when submitting
 * search/filter forms, changing auto-submit dropdowns, or clicking
 * same-page filter/tab/pagination links anywhere in the system.
 * Normal navigation to a different page still opens cleanly at the top.
 * ===================================================================== */
(function () {
    'use strict';

    var STORAGE_KEY = 'jcc_scroll_preserve';
    var MAX_AGE_MS = 15000;

    function normPath(pathname) {
        return (pathname || '/').replace(/\/+$/, '') || '/';
    }

    function saveScroll(targetPath) {
        try {
            var y = window.scrollY || window.pageYOffset || 0;
            if (y <= 0) {
                sessionStorage.removeItem(STORAGE_KEY);
                return;
            }
            var payload = {
                path: normPath(targetPath || window.location.pathname),
                y: Math.round(y),
                t: Date.now()
            };
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
        } catch (e) {
            // sessionStorage unavailable (private mode restrictions, etc.)
        }
    }

    function shouldPreserveForm(form) {
        if (!form || form.hasAttribute('data-no-preserve-scroll')) return false;
        if (form.hasAttribute('data-preserve-scroll')) return true;
        var method = (form.getAttribute('method') || 'get').toLowerCase();
        if (method !== 'get') return false;
        var target = form.getAttribute('target');
        if (target && target !== '_self') return false;
        // Only preserve when submitting to the same page
        try {
            var actionUrl = new URL(form.getAttribute('action') || window.location.href, window.location.href);
            return normPath(actionUrl.pathname) === normPath(window.location.pathname);
        } catch (e) {
            return true;
        }
    }

    // 1. Restore saved scroll position immediately on load if matching same page
    var pendingRestore = null;
    try {
        var raw = sessionStorage.getItem(STORAGE_KEY);
        if (raw) {
            var data = JSON.parse(raw);
            sessionStorage.removeItem(STORAGE_KEY);
            if (
                data &&
                typeof data.y === 'number' &&
                data.path === normPath(window.location.pathname) &&
                (Date.now() - (data.t || 0)) < MAX_AGE_MS
            ) {
                pendingRestore = data.y;
                if ('scrollRestoration' in history) {
                    history.scrollRestoration = 'manual';
                }
            }
        }
    } catch (e) {
        pendingRestore = null;
    }

    function applyRestore() {
        if (pendingRestore === null) return;
        var maxY = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
        var targetY = Math.min(pendingRestore, maxY);
        window.scrollTo({ top: targetY, behavior: 'instant' });
    }

    if (pendingRestore !== null) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () {
                applyRestore();
                requestAnimationFrame(applyRestore);
            });
        } else {
            applyRestore();
            requestAnimationFrame(applyRestore);
        }
        window.addEventListener('load', function () {
            applyRestore();
            // Brief second pass for late-rendered Chart.js canvases or fonts
            setTimeout(function () {
                applyRestore();
                pendingRestore = null;
                if ('scrollRestoration' in history) {
                    history.scrollRestoration = 'auto';
                }
            }, 120);
        }, { once: true });
    }

    // 2. Capture standard GET form submissions (search / filter forms)
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (shouldPreserveForm(form)) {
            saveScroll();
        }
    }, true);

    // 3. Capture programmatic form.submit() (e.g. onchange="this.form.submit()")
    if (window.HTMLFormElement && HTMLFormElement.prototype.submit) {
        var origSubmit = HTMLFormElement.prototype.submit;
        HTMLFormElement.prototype.submit = function () {
            try {
                if (shouldPreserveForm(this)) {
                    saveScroll();
                }
            } catch (e) {}
            return origSubmit.apply(this, arguments);
        };
    }

    // 4. Capture submit-button clicks & auto-submit input changes early
    document.addEventListener('change', function (e) {
        var el = e.target;
        if (!el || el.hasAttribute('data-no-preserve-scroll')) return;
        var onChange = el.getAttribute('onchange') || '';
        if (onChange.indexOf('submit') !== -1 && shouldPreserveForm(el.form)) {
            saveScroll();
        }
    }, true);

    // 5. Capture same-page links (filter chips, bus tabs, status tabs, clear filters, pagination)
    document.addEventListener('click', function (e) {
        var link = e.target.closest ? e.target.closest('a[href]') : null;
        if (!link) return;
        if (link.closest('#erpSidebar')) return;
        if (link.hasAttribute('data-no-preserve-scroll')) return;
        if (link.hasAttribute('download')) return;
        var target = link.getAttribute('target');
        if (target && target !== '_self') return;
        var href = link.getAttribute('href') || '';
        if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:')) {
            return;
        }
        try {
            var nextUrl = new URL(href, window.location.href);
            if (nextUrl.origin !== window.location.origin) return;
            // Only preserve scroll if navigating to the same page (different query params / filter / page)
            if (
                normPath(nextUrl.pathname) === normPath(window.location.pathname) &&
                nextUrl.search !== window.location.search
            ) {
                // Skip if clicking an explicit jump-to-section hash link
                if (nextUrl.hash && nextUrl.hash.length > 1) return;
                saveScroll(nextUrl.pathname);
            }
        } catch (err) {}
    }, true);
})();
