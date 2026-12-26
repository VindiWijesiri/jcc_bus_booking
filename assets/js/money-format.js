/* =====================================================================
 * JCC.LK - Critical System-Wide Live Monetary Input Formatter
 * Automatically formats EVERY monetary input with thousands separators
 * while typing, supports decimals, preserves caret, and strips commas
 * automatically before submitting forms to PHP (DECIMAL(15,2)).
 * ===================================================================== */
(function (window, document) {
    'use strict';

    function sanitizeRaw(value) {
        let str = String(value ?? '').replace(/,/g, '').replace(/[^0-9.]/g, '');
        const firstDot = str.indexOf('.');
        if (firstDot !== -1) {
            const before = str.slice(0, firstDot);
            const after = str.slice(firstDot + 1).replace(/\./g, '').slice(0, 2);
            str = before + '.' + after;
        }
        return str;
    }

    function formatWithCommas(raw) {
        if (raw === '' || raw === null || raw === undefined) return '';
        const cleaned = sanitizeRaw(raw);
        if (cleaned === '') return '';
        const parts = cleaned.split('.');
        let intPart = parts[0].replace(/^0+(?=\d)/, '');
        if (intPart === '') intPart = parts.length > 1 ? '0' : '';
        const formattedInt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return parts.length > 1 ? formattedInt + '.' + parts[1] : formattedInt;
    }

    function parseNumeric(value) {
        const cleaned = sanitizeRaw(value);
        if (cleaned === '' || cleaned === '.') return 0;
        const num = parseFloat(cleaned);
        return isNaN(num) ? 0 : num;
    }

    function applyFormat(input) {
        const prevVal = input.value;
        const selStart = input.selectionStart ?? prevVal.length;
        // Count digits + dot before cursor so caret stays anchored smoothly
        const beforeCursorRaw = prevVal.slice(0, selStart).replace(/,/g, '');
        const formatted = formatWithCommas(prevVal);
        if (formatted === prevVal) return;

        input.value = formatted;
        // Restore cursor position
        let targetPos = 0;
        let rawCount = 0;
        while (targetPos < formatted.length && rawCount < beforeCursorRaw.length) {
            if (formatted[targetPos] !== ',') {
                rawCount++;
            }
            targetPos++;
        }
        try {
            input.setSelectionRange(targetPos, targetPos);
        } catch (e) { /* ignore non-selectable inputs */ }
    }

    function bindInput(input) {
        if (input.dataset.moneyBound === '1') return;
        input.dataset.moneyBound = '1';
        input.setAttribute('inputmode', 'decimal');
        input.setAttribute('autocomplete', 'off');
        if (input.value !== '') {
            input.value = formatWithCommas(input.value);
        }
        input.addEventListener('input', function () {
            applyFormat(input);
            input.dispatchEvent(new CustomEvent('money:change', {
                bubbles: true,
                detail: { numeric: parseNumeric(input.value), formatted: input.value }
            }));
        });
        input.addEventListener('paste', function (e) {
            const text = (e.clipboardData || window.clipboardData)?.getData('text');
            if (text !== undefined) {
                e.preventDefault();
                input.value = formatWithCommas(text);
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
        input.addEventListener('blur', function () {
            if (input.value !== '' && input.dataset.moneyDecimals === '2') {
                const num = parseNumeric(input.value);
                input.value = num.toLocaleString('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            }
        });
    }

    function bindAll(root) {
        const scope = root || document;
        scope.querySelectorAll('.money-input, input[data-money="true"], input[data-money="1"]').forEach(bindInput);
    }

    // Strip commas on form submit so PHP receives clean numeric values (e.g., 1000000.50)
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || !form.querySelectorAll) return;
        form.querySelectorAll('.money-input, input[data-money="true"], input[data-money="1"]').forEach(function (inp) {
            inp.dataset.originalDisplay = inp.value;
            const raw = sanitizeRaw(inp.value);
            inp.value = raw === '' ? '' : raw;
        });
    }, true);

    // Observe dynamically inserted modals/forms
    const observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (m) {
            m.addedNodes.forEach(function (node) {
                if (node.nodeType === 1) {
                    if (node.matches && node.matches('.money-input, input[data-money="true"], input[data-money="1"]')) {
                        bindInput(node);
                    }
                    bindAll(node);
                }
            });
        });
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            bindAll(document);
            observer.observe(document.body, { childList: true, subtree: true });
        });
    } else {
        bindAll(document);
        observer.observe(document.body, { childList: true, subtree: true });
    }

    window.JCCMoney = {
        format: formatWithCommas,
        formatFixed: function (num) {
            const n = parseFloat(num || 0);
            return (isNaN(n) ? 0 : n).toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        },
        parse: parseNumeric,
        raw: sanitizeRaw,
        bindAll: bindAll
    };
})(window, document);
